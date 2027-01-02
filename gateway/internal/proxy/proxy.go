package proxy

import (
	"bytes"
	"context"
	"encoding/json"
	"errors"
	"io"
	"log/slog"
	"net"
	"net/http"
	"net/http/httptest"
	"net/http/httputil"
	"net/url"
	"strings"
	"time"

	"github.com/gustavo-martim-oliveira/gogate/gateway/internal/health"
	"github.com/gustavo-martim-oliveira/gogate/gateway/internal/router"
)

// Options configures the reverse proxy transport and timeout behavior.
type Options struct {
	Timeout               time.Duration
	AllowPrivateUpstreams bool
	Health                *health.Manager
	RetryNonIdempotent    bool
	FailOnUpstream5xx     bool
}

type diagnosticsContextKey struct{}

// RequestDiagnostics captures the selected destination and outcome for request-log persistence.
type RequestDiagnostics struct {
	TargetID         string
	TargetURL        string
	Attempts         int
	FailoverExecuted bool
	Error            string
}

// WithDiagnostics attaches a mutable diagnostics record to the request context.
func WithDiagnostics(ctx context.Context) (context.Context, *RequestDiagnostics) {
	diagnostics := &RequestDiagnostics{Attempts: 1}
	return context.WithValue(ctx, diagnosticsContextKey{}, diagnostics), diagnostics
}

// DiagnosticsFromContext returns the diagnostics record associated with a request.
func DiagnosticsFromContext(ctx context.Context) *RequestDiagnostics {
	diagnostics, _ := ctx.Value(diagnosticsContextKey{}).(*RequestDiagnostics)
	return diagnostics
}

// Handler forwards matched HTTP requests to upstream services via httputil.ReverseProxy.
type Handler struct {
	transport             *http.Transport
	logger                *slog.Logger
	timeout               time.Duration
	allowPrivateUpstreams bool
	health                *health.Manager
	retryNonIdempotent    bool
	failOnUpstream5xx     bool
}

var hopByHopHeaders = []string{
	"Connection",
	"Keep-Alive",
	"Proxy-Authenticate",
	"Proxy-Authorization",
	"Proxy-Connection",
	"Te",
	"Trailer",
	"Transfer-Encoding",
	"Upgrade",
}

// New creates a reusable reverse proxy handler with safe dialer and connection pooling.
func New(opts Options, logger *slog.Logger) *Handler {
	timeout := opts.Timeout
	if timeout <= 0 {
		timeout = 10 * time.Second
	}

	dialer := NewSafeDialer(opts.AllowPrivateUpstreams, timeout)
	transport := &http.Transport{
		Proxy:                 http.ProxyFromEnvironment,
		DialContext:           dialer.DialContext,
		ForceAttemptHTTP2:     true,
		MaxIdleConns:          256,
		MaxIdleConnsPerHost:   64,
		IdleConnTimeout:       90 * time.Second,
		TLSHandshakeTimeout:   5 * time.Second,
		ExpectContinueTimeout: 1 * time.Second,
		ResponseHeaderTimeout: timeout,
	}

	return &Handler{
		transport:             transport,
		logger:                logger,
		timeout:               timeout,
		allowPrivateUpstreams: opts.AllowPrivateUpstreams,
		health:                opts.Health,
		retryNonIdempotent:    opts.RetryNonIdempotent,
		failOnUpstream5xx:     opts.FailOnUpstream5xx,
	}
}

// Forward validates the target upstream and proxies the HTTP request.
func (h *Handler) TargetMetricsSnapshot() []health.TargetRecord {
	if h.health == nil {
		return nil
	}
	return h.health.TargetMetricsSnapshot()
}

// Forward validates the target upstream and proxies the HTTP request.
func (h *Handler) Forward(w http.ResponseWriter, r *http.Request, match router.MatchResult, requestID string) {
	candidates := h.availableCandidates(match.Route)
	diagnostics := DiagnosticsFromContext(r.Context())
	if len(candidates) == 0 {
		if diagnostics != nil {
			diagnostics.Error = "no healthy destination available"
		}
		if h.health != nil {
			h.health.PublishNoHealthy(match.Route.Name, match.Route.UpstreamName, requestID, "no healthy destination available")
		}
		writeProxyError(w, http.StatusServiceUnavailable, "no_healthy_destination", "no healthy upstream destination is available", requestID)
		return
	}

	retryAllowed := isIdempotentMethod(r.Method) || h.retryNonIdempotent ||
		strings.TrimSpace(r.Header.Get("Idempotency-Key")) != ""
	var body []byte
	if r.Body != nil {
		var err error
		body, err = io.ReadAll(r.Body)
		_ = r.Body.Close()
		if err != nil {
			var maxBytesErr *http.MaxBytesError
			if errors.As(err, &maxBytesErr) {
				writeProxyError(w, http.StatusRequestEntityTooLarge, "payload_too_large", "request body exceeds maximum allowed size", requestID)
				return
			}
			writeProxyError(w, http.StatusBadRequest, "invalid_request_body", "unable to read request body", requestID)
			return
		}
		r.Body = io.NopCloser(bytes.NewReader(body))
	}

	attempts := 0
	originalTarget := candidates[0]
	var lastRecorder *httptest.ResponseRecorder
	for _, candidateURL := range candidates {
		attempts++
		attemptStarted := time.Now()
		if h.health != nil {
			h.health.RecordTargetRequestStart(candidateURL)
		}
		if diagnostics != nil {
			diagnostics.TargetURL = candidateURL
			diagnostics.TargetID = targetIDByURL(match.Route, candidateURL)
			diagnostics.Attempts = attempts
			diagnostics.FailoverExecuted = attempts > 1
			diagnostics.Error = ""
		}
		targetURL, err := ValidateUpstreamURL(candidateURL, h.allowPrivateUpstreams)
		if err != nil {
			if diagnostics != nil {
				diagnostics.Error = err.Error()
			}
			h.markFailure(candidateURL, requestID, err.Error())
			if h.health != nil {
				h.health.RecordTargetResult(candidateURL, false, time.Since(attemptStarted), false, true, attempts > 1)
			}
			continue
		}

		ctx, cancel := context.WithTimeout(r.Context(), h.timeout)
		outboundReq := r.Clone(ctx)
		outboundReq.Body = io.NopCloser(bytes.NewReader(body))
		outboundReq.GetBody = func() (io.ReadCloser, error) {
			return io.NopCloser(bytes.NewReader(body)), nil
		}
		outboundReq.ContentLength = int64(len(body))

		recorder := httptest.NewRecorder()
		var transportFailure bool
		rp := &httputil.ReverseProxy{
			Transport: h.transport,
			Rewrite: func(pr *httputil.ProxyRequest) {
				pr.SetURL(targetURL)
				pr.Out.URL.Path = joinTargetPath(targetURL.Path, match.ForwardPath)
				pr.Out.URL.RawPath = ""
				stripHopByHopHeaders(pr.Out.Header)
				stripInternalHeaders(pr.Out.Header)
				pr.Out.Header.Del("X-API-Key")
				if isGatewayAPIKeyAuthorization(pr.Out.Header.Get("Authorization")) {
					pr.Out.Header.Del("Authorization")
				}
				pr.SetXForwarded()
				if requestID != "" {
					pr.Out.Header.Set("X-Request-ID", requestID)
				}
				pr.Out.Header.Set("X-GoGate-Route", match.Route.Name)
				pr.Out.Header.Set("X-GoGate-Upstream-URL", candidateURL)
			},
			ModifyResponse: func(resp *http.Response) error {
				stripHopByHopHeaders(resp.Header)
				return nil
			},
			ErrorHandler: func(rw http.ResponseWriter, req *http.Request, proxyErr error) {
				transportFailure = true
				h.handleProxyError(rw, req, proxyErr, match.Route.Name, requestID)
			},
		}
		rp.ServeHTTP(recorder, outboundReq)
		cancel()
		lastRecorder = recorder

		status := recorder.Code
		failed := transportFailure || (h.failOnUpstream5xx && status >= http.StatusInternalServerError)
		latency := time.Since(attemptStarted)
		if failed {
			reason := http.StatusText(status)
			if transportFailure {
				reason = "upstream transport failure"
			}
			if diagnostics != nil {
				diagnostics.Error = reason
			}
			h.markFailure(candidateURL, requestID, reason)
			if h.health != nil {
				h.health.RecordTargetResult(candidateURL, false, latency, status == http.StatusGatewayTimeout, transportFailure, attempts > 1)
			}
			if attempts < len(candidates) && retryAllowed {
				continue
			}
		} else {
			if diagnostics != nil {
				diagnostics.Error = ""
			}
			h.markSuccess(candidateURL, requestID)
			if h.health != nil {
				h.health.RecordTargetResult(candidateURL, true, latency, false, false, attempts > 1)
			}
			if attempts > 1 && h.health != nil {
				h.health.PublishFailover(match.Route.Name, match.Route.UpstreamName, originalTarget, candidateURL, requestID, "success", attempts)
			}
			copyResponse(w, recorder)
			return
		}

		if attempts >= len(candidates) || !retryAllowed {
			break
		}
	}

	if h.health != nil {
		h.health.PublishFailover(match.Route.Name, match.Route.UpstreamName, originalTarget, "", requestID, "failed", attempts)
		h.health.PublishNoHealthy(match.Route.Name, match.Route.UpstreamName, requestID, "all healthy destinations failed")
	}
	if lastRecorder != nil && lastRecorder.Code == http.StatusGatewayTimeout {
		copyResponse(w, lastRecorder)
		return
	}
	if lastRecorder != nil && lastRecorder.Code == http.StatusBadGateway {
		copyResponse(w, lastRecorder)
		return
	}
	writeProxyError(w, http.StatusBadGateway, "bad_gateway", "upstream service unavailable", requestID)
}

func (h *Handler) availableCandidates(route router.Route) []string {
	candidates := make([]string, 0, len(route.UpstreamURLs)+1)
	seen := make(map[string]struct{})
	if route.UpstreamURL != "" {
		if h.health == nil || h.health.Allowed(route.UpstreamURL) {
			candidates = append(candidates, route.UpstreamURL)
			seen[route.UpstreamURL] = struct{}{}
		}
	}
	for _, candidate := range route.UpstreamURLs {
		if candidate == "" {
			continue
		}
		if h.health != nil && !h.health.Allowed(candidate) {
			continue
		}
		if _, ok := seen[candidate]; ok {
			continue
		}
		seen[candidate] = struct{}{}
		candidates = append(candidates, candidate)
	}
	if len(candidates) == 0 && route.UpstreamURL != "" {
		if h.health == nil || h.health.Allowed(route.UpstreamURL) {
			candidates = append(candidates, route.UpstreamURL)
		}
	}
	return candidates
}

func (h *Handler) markFailure(url, requestID, errMessage string) {
	if h.health == nil {
		return
	}
	h.health.RecordFailure(url, requestID, errMessage)
}

func targetIDByURL(route router.Route, targetURL string) string {
	for i, url := range route.UpstreamURLs {
		if url == targetURL && i < len(route.TargetIDs) {
			return route.TargetIDs[i]
		}
	}
	return ""
}

func (h *Handler) markSuccess(url, requestID string) {
	if h.health == nil {
		return
	}
	h.health.RecordSuccess(url, requestID)
}

func isIdempotentMethod(method string) bool {
	switch strings.ToUpper(method) {
	case http.MethodGet, http.MethodHead, http.MethodOptions, http.MethodTrace:
		return true
	default:
		return false
	}
}

func isGatewayAPIKeyAuthorization(header string) bool {
	fields := strings.Fields(header)
	return len(fields) == 2 &&
		strings.EqualFold(fields[0], "Bearer") &&
		strings.HasPrefix(fields[1], "gg_")
}

func copyResponse(w http.ResponseWriter, recorder *httptest.ResponseRecorder) {
	for key, values := range recorder.Header() {
		for _, value := range values {
			w.Header().Add(key, value)
		}
	}
	w.WriteHeader(recorder.Code)
	_, _ = w.Write(recorder.Body.Bytes())
}

func (h *Handler) handleProxyError(w http.ResponseWriter, req *http.Request, proxyErr error, routeName, requestID string) {
	var maxBytesErr *http.MaxBytesError
	if errors.As(proxyErr, &maxBytesErr) {
		h.logger.Warn("request payload exceeded max body limit",
			"request_id", requestID,
			"route", routeName,
			"limit", maxBytesErr.Limit,
		)
		writeProxyError(w, http.StatusRequestEntityTooLarge, "payload_too_large", "request body exceeds maximum allowed size", requestID)
		return
	}

	var networkError net.Error
	isTimeout := errors.Is(proxyErr, context.DeadlineExceeded) ||
		errors.Is(req.Context().Err(), context.DeadlineExceeded) ||
		errors.As(proxyErr, &networkError) && networkError.Timeout()
	if isTimeout {
		h.logger.Warn("upstream request timed out",
			"request_id", requestID,
			"route", routeName,
			"error", proxyErr,
		)
		writeProxyError(w, http.StatusGatewayTimeout, "gateway_timeout", "upstream service timed out", requestID)
		return
	}

	if errors.Is(proxyErr, ErrSSRFBlocked) {
		h.logger.Warn("upstream connection blocked by SSRF protection",
			"request_id", requestID,
			"route", routeName,
			"error", proxyErr,
		)
		writeProxyError(w, http.StatusBadGateway, "upstream_blocked", "upstream target is unavailable", requestID)
		return
	}

	h.logger.Error("upstream proxy failure",
		"request_id", requestID,
		"route", routeName,
		"error", proxyErr,
	)
	writeProxyError(w, http.StatusBadGateway, "bad_gateway", "upstream service unavailable", requestID)
}

func joinTargetPath(basePath, forwardPath string) string {
	base := strings.TrimRight(basePath, "/")
	if forwardPath == "" {
		if base == "" {
			return "/"
		}
		return base
	}
	if !strings.HasPrefix(forwardPath, "/") {
		forwardPath = "/" + forwardPath
	}
	if base == "" {
		return forwardPath
	}
	if forwardPath == "/" {
		return base
	}
	return base + forwardPath
}

func stripHopByHopHeaders(headers http.Header) {
	if connHeader := headers.Get("Connection"); connHeader != "" {
		for _, field := range strings.Split(connHeader, ",") {
			if name := strings.TrimSpace(field); name != "" {
				headers.Del(name)
			}
		}
	}
	for _, h := range hopByHopHeaders {
		headers.Del(h)
	}
}

func stripInternalHeaders(headers http.Header) {
	for key := range headers {
		if strings.HasPrefix(strings.ToLower(key), "x-gogate-") {
			headers.Del(key)
		}
	}
}

func writeProxyError(w http.ResponseWriter, statusCode int, code, message, requestID string) {
	w.Header().Set("Content-Type", "application/json")
	if requestID != "" {
		w.Header().Set("X-Request-ID", requestID)
	}
	w.WriteHeader(statusCode)
	_ = json.NewEncoder(w).Encode(map[string]string{
		"error":      message,
		"code":       code,
		"request_id": requestID,
	})
}

// TargetURL parses an already-validated route upstream URL (exported for helper diagnostics).
func TargetURL(raw string) (*url.URL, error) {
	return url.Parse(raw)
}
