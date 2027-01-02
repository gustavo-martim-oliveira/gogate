package server

import (
	"context"
	"crypto/rand"
	"crypto/sha256"
	"crypto/subtle"
	"encoding/hex"
	"encoding/json"
	"errors"
	"log/slog"
	"net/http"
	"net/netip"
	"sort"
	"strconv"
	"strings"
	"sync/atomic"
	"time"

	"github.com/gustavo-martim-oliveira/gogate/gateway/internal/config"
	"github.com/gustavo-martim-oliveira/gogate/gateway/internal/controlplane"
	"github.com/gustavo-martim-oliveira/gogate/gateway/internal/health"
	"github.com/gustavo-martim-oliveira/gogate/gateway/internal/observability"
	"github.com/gustavo-martim-oliveira/gogate/gateway/internal/proxy"
	"github.com/gustavo-martim-oliveira/gogate/gateway/internal/ratelimit"
	"github.com/gustavo-martim-oliveira/gogate/gateway/internal/router"
)

type contextKey string

const requestIDContextKey contextKey = "request_id"
const apiClientContextKey contextKey = "api_client"
const blockReasonContextKey contextKey = "block_reason"

// withBlockReason attaches a mutable block-reason slot used to classify denials in request logs.
func withBlockReason(ctx context.Context) (context.Context, *string) {
	reason := new(string)
	return context.WithValue(ctx, blockReasonContextKey, reason), reason
}

func setBlockReason(r *http.Request, reason string) {
	if slot, ok := r.Context().Value(blockReasonContextKey).(*string); ok && slot != nil {
		*slot = reason
	}
}

// APIClientIdentity identifies the API client authenticated for the current request.
type APIClientIdentity struct {
	ID       int64
	Name     string
	APIKeyID int64
}

// APIClientFromContext returns the authenticated API client associated with ctx.
func APIClientFromContext(ctx context.Context) (APIClientIdentity, bool) {
	client, ok := ctx.Value(apiClientContextKey).(APIClientIdentity)

	return client, ok
}

// Server wraps the GoGate HTTP server, health readiness state, router, and reverse proxy.
type Server struct {
	httpServer     *http.Server
	logger         *slog.Logger
	router         *router.Router
	proxy          *proxy.Handler
	maxBodyBytes   int64
	ready          atomic.Bool
	controlPlane       *controlplane.Syncer
	rateLimiter        *ratelimit.Limiter
	eventSender        *observability.EventSender
	metricsToken       string
	requestsTotal      atomic.Uint64
	requestsSuccess    atomic.Uint64
	requestsFailed     atomic.Uint64
	status2xx          atomic.Uint64
	status3xx          atomic.Uint64
	status4xx          atomic.Uint64
	status5xx          atomic.Uint64
	rateLimitEvents           atomic.Uint64
	clientAuthenticatedTotal  atomic.Uint64
	clientAuthorizationDenied atomic.Uint64
	clientStatus2xx           atomic.Uint64
	clientStatus3xx           atomic.Uint64
	clientStatus4xx           atomic.Uint64
	clientStatus5xx           atomic.Uint64
	activeConnections         atomic.Int64
	latencyBucketCount [10]atomic.Uint64
	latencySumMs       atomic.Uint64
}

var latencyBucketBoundsMs = [10]int64{10, 25, 50, 100, 250, 500, 1000, 2500, 5000, 10000}

// New constructs a configured HTTP server with liveness/readiness endpoints and proxy routing.
func New(cfg config.Config, logger *slog.Logger, rtr *router.Router, proxyHandler *proxy.Handler) *Server {
	s := &Server{
		logger:       logger,
		router:       rtr,
		proxy:        proxyHandler,
		maxBodyBytes: cfg.MaxBodyBytes,
		metricsToken: cfg.MetricsToken,
		eventSender:  observability.NewEventSender(cfg.ControlPlaneURL, cfg.ControlPlaneToken, logger),
	}
	s.ready.Store(true)

	mux := http.NewServeMux()
	mux.HandleFunc("GET /health", s.handleHealth)
	mux.HandleFunc("GET /ready", s.handleReady)
	mux.HandleFunc("GET /metrics", s.handleMetrics)
	mux.HandleFunc("/", s.handleProxy)

	handler := s.requestIDMiddleware(s.loggingMiddleware(mux))

	s.httpServer = &http.Server{
		Addr:         cfg.Address(),
		Handler:      handler,
		ReadTimeout:  cfg.ReadTimeout,
		WriteTimeout: cfg.WriteTimeout,
		IdleTimeout:  cfg.IdleTimeout,
	}

	return s
}

// Handler exposes the wrapped HTTP handler for testing with httptest.
func (s *Server) Handler() http.Handler {
	return s.httpServer.Handler
}

// SetReady toggles whether the gateway reports ready to accept traffic.
func (s *Server) SetReady(ready bool) {
	s.ready.Store(ready)
}

func (s *Server) SetControlPlane(syncer *controlplane.Syncer) {
	s.controlPlane = syncer
}

func (s *Server) SetRateLimiter(limiter *ratelimit.Limiter) {
	s.rateLimiter = limiter
}

// Start begins listening for incoming HTTP connections.
func (s *Server) Start() error {
	s.logger.Info("starting gogate http server", "addr", s.httpServer.Addr)
	return s.httpServer.ListenAndServe()
}

// Shutdown marks the instance as not ready and gracefully drains active requests.
func (s *Server) Shutdown(ctx context.Context) error {
	s.ready.Store(false)
	s.logger.Info("shutting down gogate http server")
	return s.httpServer.Shutdown(ctx)
}

func (s *Server) handleHealth(w http.ResponseWriter, r *http.Request) {
	writeJSON(w, http.StatusOK, map[string]string{
		"status":  "ok",
		"service": "gogate-gateway",
	})
}

func (s *Server) handleReady(w http.ResponseWriter, r *http.Request) {
	if !s.ready.Load() {
		writeJSON(w, http.StatusServiceUnavailable, map[string]string{
			"status":  "not_ready",
			"service": "gogate-gateway",
		})
		return
	}

	writeJSON(w, http.StatusOK, map[string]string{
		"status":  "ready",
		"service": "gogate-gateway",
	})
}

func (s *Server) SetEventSender(sender *observability.EventSender) {
	s.eventSender = sender
}

func (s *Server) authorizeMetrics(r *http.Request) bool {
	if s.metricsToken == "" {
		return true
	}
	auth := strings.TrimSpace(r.Header.Get("Authorization"))
	if !strings.HasPrefix(strings.ToLower(auth), "bearer ") {
		return false
	}
	provided := strings.TrimSpace(auth[len("Bearer "):])
	return subtle.ConstantTimeCompare([]byte(provided), []byte(s.metricsToken)) == 1
}

func (s *Server) handleMetrics(w http.ResponseWriter, r *http.Request) {
	if !s.authorizeMetrics(r) {
		writeJSON(w, http.StatusUnauthorized, map[string]string{
			"error": "unauthorized metrics access",
			"code":  "metrics_unauthorized",
		})
		return
	}

	w.Header().Set("Content-Type", "text/plain; version=0.0.4; charset=utf-8")
	var body strings.Builder
	total := s.requestsTotal.Load()
	body.WriteString(
		"# HELP gogate_gateway_up Whether the gateway process is up.\n" +
			"# TYPE gogate_gateway_up gauge\n" +
			"gogate_gateway_up 1\n" +
			"# HELP gogate_active_connections Number of HTTP requests currently in flight.\n" +
			"# TYPE gogate_active_connections gauge\n" +
			"gogate_active_connections " + strconv.FormatInt(s.activeConnections.Load(), 10) + "\n" +
			"# HELP gogate_requests_total Total HTTP requests handled by the gateway.\n" +
			"# TYPE gogate_requests_total counter\n" +
			"gogate_requests_total " + strconv.FormatUint(total, 10) + "\n" +
			"# HELP gogate_requests_successful_total HTTP requests ending with status below 400.\n" +
			"# TYPE gogate_requests_successful_total counter\n" +
			"gogate_requests_successful_total " + strconv.FormatUint(s.requestsSuccess.Load(), 10) + "\n" +
			"# HELP gogate_request_errors_total HTTP requests ending with status 400 or above.\n" +
			"# TYPE gogate_request_errors_total counter\n" +
			"gogate_request_errors_total " + strconv.FormatUint(s.requestsFailed.Load(), 10) + "\n" +
			"# HELP gogate_rate_limit_events_total Total requests rejected by rate limiting.\n" +
			"# TYPE gogate_rate_limit_events_total counter\n" +
			"gogate_rate_limit_events_total " + strconv.FormatUint(s.rateLimitEvents.Load(), 10) + "\n" +
			"# HELP gogate_client_authenticated_requests_total Requests authenticated with an API client key.\n" +
			"# TYPE gogate_client_authenticated_requests_total counter\n" +
			"gogate_client_authenticated_requests_total " + strconv.FormatUint(s.clientAuthenticatedTotal.Load(), 10) + "\n" +
			"# HELP gogate_client_authorization_denied_total Requests denied by API client access policies.\n" +
			"# TYPE gogate_client_authorization_denied_total counter\n" +
			"gogate_client_authorization_denied_total " + strconv.FormatUint(s.clientAuthorizationDenied.Load(), 10) + "\n" +
			"# HELP gogate_client_requests_by_status_class_total Authenticated API client requests grouped by status class.\n" +
			"# TYPE gogate_client_requests_by_status_class_total counter\n" +
			"gogate_client_requests_by_status_class_total{class=\"2xx\"} " + strconv.FormatUint(s.clientStatus2xx.Load(), 10) + "\n" +
			"gogate_client_requests_by_status_class_total{class=\"3xx\"} " + strconv.FormatUint(s.clientStatus3xx.Load(), 10) + "\n" +
			"gogate_client_requests_by_status_class_total{class=\"4xx\"} " + strconv.FormatUint(s.clientStatus4xx.Load(), 10) + "\n" +
			"gogate_client_requests_by_status_class_total{class=\"5xx\"} " + strconv.FormatUint(s.clientStatus5xx.Load(), 10) + "\n" +
			"# HELP gogate_requests_by_status_class_total Total HTTP requests grouped by status class.\n" +
			"# TYPE gogate_requests_by_status_class_total counter\n" +
			"gogate_requests_by_status_class_total{class=\"2xx\"} " + strconv.FormatUint(s.status2xx.Load(), 10) + "\n" +
			"gogate_requests_by_status_class_total{class=\"3xx\"} " + strconv.FormatUint(s.status3xx.Load(), 10) + "\n" +
			"gogate_requests_by_status_class_total{class=\"4xx\"} " + strconv.FormatUint(s.status4xx.Load(), 10) + "\n" +
			"gogate_requests_by_status_class_total{class=\"5xx\"} " + strconv.FormatUint(s.status5xx.Load(), 10) + "\n",
	)

	// Request latency histogram (cumulative buckets).
	body.WriteString("# HELP gogate_request_duration_ms HTTP request duration in milliseconds.\n")
	body.WriteString("# TYPE gogate_request_duration_ms histogram\n")
	var cumulative uint64
	for i, bound := range latencyBucketBoundsMs {
		cumulative += s.latencyBucketCount[i].Load()
		body.WriteString("gogate_request_duration_ms_bucket{le=\"" + strconv.FormatInt(bound, 10) + "\"} " + strconv.FormatUint(cumulative, 10) + "\n")
	}
	body.WriteString("gogate_request_duration_ms_bucket{le=\"+Inf\"} " + strconv.FormatUint(total, 10) + "\n")
	body.WriteString("gogate_request_duration_ms_sum " + strconv.FormatUint(s.latencySumMs.Load(), 10) + "\n")
	body.WriteString("gogate_request_duration_ms_count " + strconv.FormatUint(total, 10) + "\n")

	targets := s.proxy.TargetMetricsSnapshot()
	sort.Slice(targets, func(i, j int) bool { return targets[i].URL < targets[j].URL })
	if len(targets) > 0 {
		body.WriteString("# HELP gogate_target_requests_total Total requests received by target.\n")
		body.WriteString("# TYPE gogate_target_requests_total counter\n")
		body.WriteString("# HELP gogate_target_successful_requests_total Successful requests received by target.\n")
		body.WriteString("# TYPE gogate_target_successful_requests_total counter\n")
		body.WriteString("# HELP gogate_target_error_requests_total Failed requests received by target.\n")
		body.WriteString("# TYPE gogate_target_error_requests_total counter\n")
		body.WriteString("# HELP gogate_target_in_progress Requests currently in flight to target.\n")
		body.WriteString("# TYPE gogate_target_in_progress gauge\n")
		body.WriteString("# HELP gogate_target_timeouts_total Requests timing out against target.\n")
		body.WriteString("# TYPE gogate_target_timeouts_total counter\n")
		body.WriteString("# HELP gogate_target_connection_failures_total Connection failures against target.\n")
		body.WriteString("# TYPE gogate_target_connection_failures_total counter\n")
		body.WriteString("# HELP gogate_target_failover_attempts_total Failover attempts involving target.\n")
		body.WriteString("# TYPE gogate_target_failover_attempts_total counter\n")
		body.WriteString("# HELP gogate_target_latency_average_ms Average latency in milliseconds for target.\n")
		body.WriteString("# TYPE gogate_target_latency_average_ms gauge\n")
		body.WriteString("# HELP gogate_target_latency_minimum_ms Minimum latency in milliseconds for target.\n")
		body.WriteString("# TYPE gogate_target_latency_minimum_ms gauge\n")
		body.WriteString("# HELP gogate_target_latency_maximum_ms Maximum latency in milliseconds for target.\n")
		body.WriteString("# TYPE gogate_target_latency_maximum_ms gauge\n")
		body.WriteString("# HELP gogate_target_latency_p50_ms P50 latency in milliseconds for target.\n")
		body.WriteString("# TYPE gogate_target_latency_p50_ms gauge\n")
		body.WriteString("# HELP gogate_target_latency_p95_ms P95 latency in milliseconds for target.\n")
		body.WriteString("# TYPE gogate_target_latency_p95_ms gauge\n")
		body.WriteString("# HELP gogate_target_latency_p99_ms P99 latency in milliseconds for target.\n")
		body.WriteString("# TYPE gogate_target_latency_p99_ms gauge\n")
		body.WriteString("# HELP gogate_target_healthy Whether the target is currently healthy (1) or not (0).\n")
		body.WriteString("# TYPE gogate_target_healthy gauge\n")
		body.WriteString("# HELP gogate_target_circuit_open Whether the target circuit breaker is open (1) or not (0).\n")
		body.WriteString("# TYPE gogate_target_circuit_open gauge\n")
	}
	for _, target := range targets {
		label := `target=` + strconv.Quote(target.URL)
		latencies := append([]int64(nil), target.LatencySamples...)
		sort.Slice(latencies, func(i, j int) bool { return latencies[i] < latencies[j] })
		average := int64(0)
		for _, latency := range latencies {
			average += latency
		}
		if len(latencies) > 0 {
			average /= int64(len(latencies))
		}
		body.WriteString("gogate_target_requests_total{" + label + "} " + strconv.FormatUint(target.TotalRequests, 10) + "\n")
		body.WriteString("gogate_target_successful_requests_total{" + label + "} " + strconv.FormatUint(target.SuccessfulRequests, 10) + "\n")
		body.WriteString("gogate_target_error_requests_total{" + label + "} " + strconv.FormatUint(target.ErrorRequests, 10) + "\n")
		body.WriteString("gogate_target_in_progress{" + label + "} " + strconv.FormatUint(target.InProgress, 10) + "\n")
		body.WriteString("gogate_target_timeouts_total{" + label + "} " + strconv.FormatUint(target.Timeouts, 10) + "\n")
		body.WriteString("gogate_target_connection_failures_total{" + label + "} " + strconv.FormatUint(target.ConnectionFailures, 10) + "\n")
		body.WriteString("gogate_target_failover_attempts_total{" + label + "} " + strconv.FormatUint(target.FailoverAttempts, 10) + "\n")
		body.WriteString("gogate_target_latency_average_ms{" + label + "} " + strconv.FormatInt(average, 10) + "\n")
		if len(latencies) > 0 {
			body.WriteString("gogate_target_latency_minimum_ms{" + label + "} " + strconv.FormatInt(latencies[0], 10) + "\n")
			body.WriteString("gogate_target_latency_maximum_ms{" + label + "} " + strconv.FormatInt(latencies[len(latencies)-1], 10) + "\n")
		} else {
			body.WriteString("gogate_target_latency_minimum_ms{" + label + "} 0\n")
			body.WriteString("gogate_target_latency_maximum_ms{" + label + "} 0\n")
		}
		body.WriteString("gogate_target_latency_p50_ms{" + label + "} " + strconv.FormatInt(percentileLatency(latencies, 50), 10) + "\n")
		body.WriteString("gogate_target_latency_p95_ms{" + label + "} " + strconv.FormatInt(percentileLatency(latencies, 95), 10) + "\n")
		body.WriteString("gogate_target_latency_p99_ms{" + label + "} " + strconv.FormatInt(percentileLatency(latencies, 99), 10) + "\n")
		body.WriteString("gogate_target_healthy{" + label + "} " + map[bool]string{true: "1", false: "0"}[target.State == health.StateHealthy] + "\n")
		body.WriteString("gogate_target_circuit_open{" + label + "} " + map[bool]string{true: "1", false: "0"}[target.Circuit == health.CircuitOpen] + "\n")
	}
	_, _ = w.Write([]byte(body.String()))
}

func percentileLatency(values []int64, percentile int) int64 {
	if len(values) == 0 {
		return 0
	}
	index := (percentile*len(values)+99)/100 - 1
	if index < 0 {
		index = 0
	}
	if index >= len(values) {
		index = len(values) - 1
	}
	return values[index]
}

func (s *Server) handleProxy(w http.ResponseWriter, r *http.Request) {
	requestID, _ := r.Context().Value(requestIDContextKey).(string)

	if s.router == nil || s.proxy == nil {
		writeJSON(w, http.StatusServiceUnavailable, map[string]string{
			"error":      "gateway routing is not initialized",
			"code":       "gateway_uninitialized",
			"request_id": requestID,
		})
		return
	}

	if s.maxBodyBytes > 0 && r.Body != nil {
		r.Body = http.MaxBytesReader(w, r.Body, s.maxBodyBytes)
	}

	var snapshot *controlplane.Snapshot
	if s.controlPlane != nil {
		snapshot = s.controlPlane.CurrentSnapshot()
	}

	var trustedProxies []netip.Prefix
	if snapshot != nil {
		trustedProxies = snapshot.TrustedProxies
	}
	clientIP := resolveClientIP(r, trustedProxies)
	match, err := s.router.MatchWithIP(r.Method, r.URL.Path, clientIP)
	if err != nil {
		var methodErr *router.MethodNotAllowedError
		if errors.As(err, &methodErr) {
			if len(methodErr.AllowedMethods) > 0 {
				w.Header().Set("Allow", strings.Join(methodErr.AllowedMethods, ", "))
			}
			writeJSON(w, http.StatusMethodNotAllowed, map[string]string{
				"error":      "method not allowed for route",
				"code":       "method_not_allowed",
				"request_id": requestID,
			})
			return
		}

		writeJSON(w, http.StatusNotFound, map[string]string{
			"error":      "no matching route found",
			"code":       "route_not_found",
			"request_id": requestID,
		})
		return
	}
	defer match.Release()

	originalRequest := r
	authenticatedRequest, apiKeyHash, authErr := authenticateAPIKey(r, snapshot, match.Route.RequireAPIKey)
	r = authenticatedRequest
	if originalRequest != nil && authenticatedRequest != nil {
		*originalRequest = *authenticatedRequest
		r = originalRequest
	}
	if authErr != nil {
		writeJSON(w, authErr.statusCode, map[string]string{
			"error":      authErr.message,
			"code":       authErr.code,
			"request_id": requestID,
		})
		return
	}

	if _, authenticated := APIClientFromContext(r.Context()); authenticated {
		s.clientAuthenticatedTotal.Add(1)
		if authzErr := authorizeClient(match, r, snapshot); authzErr != nil {
			if authzErr.statusCode == http.StatusForbidden {
				setBlockReason(r, "authorization_denied")
				s.clientAuthorizationDenied.Add(1)
			}
			writeJSON(w, authzErr.statusCode, map[string]string{
				"error":      authzErr.message,
				"code":       authzErr.code,
				"request_id": requestID,
			})
			return
		}
	}

	if snapshot != nil {
		if match.Route.RateLimitPolicyID != "" && s.rateLimiter != nil {
			policyID, parseErr := strconv.ParseInt(match.Route.RateLimitPolicyID, 10, 64)
			if parseErr == nil {
				if policy, ok := snapshot.Policies[policyID]; ok {
					identity := r.RemoteAddr
					if apiKeyHash != "" {
						identity = apiKeyHash
					}
					limitKey := "gogate:ratelimit:" + match.Route.RateLimitPolicyID + ":" + sha256Hex(identity)
					result, limitErr := s.rateLimiter.Allow(
						r.Context(),
						limitKey,
						policy.MaxRequests,
						time.Duration(policy.WindowSeconds)*time.Second,
					)
					if limitErr != nil {
						s.logger.Warn("distributed rate limiter unavailable; allowing request",
							"request_id", requestID,
							"route", match.Route.Name,
							"error", limitErr,
						)
					} else {
						w.Header().Set("X-RateLimit-Limit", strconv.Itoa(policy.MaxRequests))
						w.Header().Set("X-RateLimit-Remaining", strconv.FormatInt(result.Remaining, 10))
						if !result.Allowed {
							setBlockReason(r, "rate_limit_exceeded")
							w.Header().Set("Retry-After", strconv.FormatInt(int64(result.RetryAfter.Seconds()), 10))
							writeJSON(w, http.StatusTooManyRequests, map[string]string{
								"error":      "rate limit exceeded",
								"code":       "rate_limit_exceeded",
								"request_id": requestID,
							})
							return
						}
					}
				}

				if s.rateLimiter != nil {
					targetIndex := targetIndexByURL(match.Route, match.Route.UpstreamURL)
					if targetIndex >= 0 && targetIndex < len(match.Route.TargetRateLimitEnabled) &&
						match.Route.TargetRateLimitEnabled[targetIndex] &&
						targetIndex < len(match.Route.TargetRateLimitMaxRequests) &&
						targetIndex < len(match.Route.TargetRateLimitWindowSeconds) {
						maxRequests := match.Route.TargetRateLimitMaxRequests[targetIndex]
						windowSeconds := match.Route.TargetRateLimitWindowSeconds[targetIndex]
						if maxRequests > 0 && windowSeconds > 0 {
							targetID := ""
							if targetIndex < len(match.Route.TargetIDs) {
								targetID = match.Route.TargetIDs[targetIndex]
							}
							identity := r.RemoteAddr
							if apiKeyHash != "" {
								identity = apiKeyHash
							}
							limitKey := "gogate:ratelimit:target:" + targetID + ":" + sha256Hex(identity)
							result, limitErr := s.rateLimiter.Allow(
								r.Context(),
								limitKey,
								maxRequests,
								time.Duration(windowSeconds)*time.Second,
							)
							if limitErr != nil {
								s.logger.Warn("target rate limiter unavailable; allowing request",
									"request_id", requestID,
									"target_id", targetID,
									"error", limitErr,
								)
							} else {
								w.Header().Set("X-Target-RateLimit-Limit", strconv.Itoa(maxRequests))
								w.Header().Set("X-Target-RateLimit-Remaining", strconv.FormatInt(result.Remaining, 10))
								if !result.Allowed {
									setBlockReason(r, "target_rate_limit_exceeded")
									w.Header().Set("Retry-After", strconv.FormatInt(int64(result.RetryAfter.Seconds()), 10))
									writeJSON(w, http.StatusTooManyRequests, map[string]string{
										"error":      "target rate limit exceeded",
										"code":       "target_rate_limit_exceeded",
										"request_id": requestID,
									})
									return
								}
							}
						}
					}
				}
			}
		}
	}

	s.proxy.Forward(w, r, match, requestID)
}

type authenticationError struct {
	statusCode int
	code       string
	message    string
}

func targetIndexByURL(route router.Route, targetURL string) int {
	for i, url := range route.UpstreamURLs {
		if url == targetURL {
			return i
		}
	}
	return -1
}

func authenticateAPIKey(r *http.Request, snapshot *controlplane.Snapshot, required bool) (*http.Request, string, *authenticationError) {
	plainKey := extractGatewayAPIKey(r)
	if snapshot == nil {
		if required || plainKey != "" {
			return r, "", &authenticationError{
				statusCode: http.StatusServiceUnavailable,
				code:       "authentication_unavailable",
				message:    "API key validation is temporarily unavailable",
			}
		}
		return r, "", nil
	}

	if plainKey == "" {
		if required {
			return r, "", &authenticationError{
				statusCode: http.StatusUnauthorized,
				code:       "api_key_required",
				message:    "API key is required",
			}
		}
		return r, "", nil
	}

	keyHash := sha256Hex(plainKey)
	record, ok := snapshot.APIKeysByHash[keyHash]
	if !ok || subtle.ConstantTimeCompare([]byte(record.KeyHash), []byte(keyHash)) != 1 ||
		!record.IsActive || !record.ClientIsActive {
		return r, "", &authenticationError{
			statusCode: http.StatusUnauthorized,
			code:       "invalid_api_key",
			message:    "The provided API key is invalid",
		}
	}
	if record.ExpiresAt != nil && !time.Now().Before(*record.ExpiresAt) {
		return r, "", &authenticationError{
			statusCode: http.StatusUnauthorized,
			code:       "expired_api_key",
			message:    "The provided API key has expired",
		}
	}

	ctx := context.WithValue(r.Context(), apiClientContextKey, APIClientIdentity{
		ID:       record.APIClientID,
		Name:     record.ClientName,
		APIKeyID: record.ID,
	})

	return r.WithContext(ctx), keyHash, nil
}

func (s *Server) requestIDMiddleware(next http.Handler) http.Handler {
	return http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		requestID := r.Header.Get("X-Request-ID")
		if requestID == "" {
			requestID = generateRequestID()
		}

		w.Header().Set("X-Request-ID", requestID)
		ctx := context.WithValue(r.Context(), requestIDContextKey, requestID)
		next.ServeHTTP(w, r.WithContext(ctx))
	})
}

func (s *Server) loggingMiddleware(next http.Handler) http.Handler {
	return http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		start := time.Now()
		diagnosticsContext, diagnostics := proxy.WithDiagnostics(r.Context())
		diagnosticsContext, blockReason := withBlockReason(diagnosticsContext)
		r = r.WithContext(diagnosticsContext)
		recorder := &statusRecorder{
			ResponseWriter: w,
			statusCode:     http.StatusOK,
		}

		s.activeConnections.Add(1)
		next.ServeHTTP(recorder, r)
		s.activeConnections.Add(-1)

		duration := time.Since(start)
		durationMs := duration.Milliseconds()
		s.requestsTotal.Add(1)
		s.latencySumMs.Add(uint64(max(0, durationMs)))
		for i, bound := range latencyBucketBoundsMs {
			if durationMs <= bound {
				s.latencyBucketCount[i].Add(1)
				break
			}
		}
		switch {
		case recorder.statusCode >= 200 && recorder.statusCode < 300:
			s.status2xx.Add(1)
			s.requestsSuccess.Add(1)
		case recorder.statusCode >= 300 && recorder.statusCode < 400:
			s.status3xx.Add(1)
			s.requestsSuccess.Add(1)
		case recorder.statusCode >= 400 && recorder.statusCode < 500:
			s.status4xx.Add(1)
			s.requestsFailed.Add(1)
			if recorder.statusCode == http.StatusTooManyRequests {
				s.rateLimitEvents.Add(1)
			}
		case recorder.statusCode >= 500:
			s.status5xx.Add(1)
			s.requestsFailed.Add(1)
		}
		if _, authenticated := APIClientFromContext(r.Context()); authenticated {
			switch {
			case recorder.statusCode >= 200 && recorder.statusCode < 300:
				s.clientStatus2xx.Add(1)
			case recorder.statusCode >= 300 && recorder.statusCode < 400:
				s.clientStatus3xx.Add(1)
			case recorder.statusCode >= 400 && recorder.statusCode < 500:
				s.clientStatus4xx.Add(1)
			case recorder.statusCode >= 500:
				s.clientStatus5xx.Add(1)
			}
		}
		requestID, _ := r.Context().Value(requestIDContextKey).(string)

		if recorder.statusCode >= 500 && s.eventSender != nil {
			s.eventSender.Emit(observability.OperationalEvent{
				Type:        "gateway_internal_error",
				Severity:    "critical",
				RequestID:   requestID,
				ServiceName: "gogate-gateway",
				RoutePath:   r.URL.Path,
				TargetID:    diagnostics.TargetID,
				TargetURL:   diagnostics.TargetURL,
				Attempts:    diagnostics.Attempts,
				Error:       diagnostics.Error,
			})
		} else if diagnostics.FailoverExecuted && s.eventSender != nil {
			s.eventSender.Emit(observability.OperationalEvent{
				Type:        "failover_executed",
				Severity:    "warning",
				RequestID:   requestID,
				ServiceName: "gogate-gateway",
				RoutePath:   r.URL.Path,
				TargetID:    diagnostics.TargetID,
				TargetURL:   diagnostics.TargetURL,
				Attempts:    diagnostics.Attempts,
				Error:       diagnostics.Error,
			})
		}

		s.logger.Info("http_request",
			"request_id", requestID,
			"method", r.Method,
			"path", r.URL.Path,
			"status", recorder.statusCode,
			"duration_ms", float64(duration.Microseconds())/1000.0,
		)

		if s.rateLimiter != nil {
			routeID := ""
			upstreamID := ""
			apiClientID := int64(0)
			if match, err := s.router.Match(r.Method, r.URL.Path); err == nil {
				routeID = match.Route.ID
				upstreamID = match.Route.UpstreamID
			}
			if identity, ok := APIClientFromContext(r.Context()); ok {
				apiClientID = identity.ID
			}
			payload := map[string]any{
				"request_id":        requestID,
				"route_id":          routeID,
				"upstream_id":       upstreamID,
				"api_client_id":     apiClientID,
				"method":            r.Method,
				"path":              r.URL.Path,
				"response_status":   recorder.statusCode,
				"block_reason":      *blockReason,
				"response_time_ms":  duration.Milliseconds(),
				"target_id":         diagnostics.TargetID,
				"target_url":        diagnostics.TargetURL,
				"attempts":          diagnostics.Attempts,
				"failover_executed": diagnostics.FailoverExecuted,
				"error":             diagnostics.Error,
				"ip_address":        r.RemoteAddr,
				"created_at":        time.Now().UTC().Format(time.RFC3339),
			}
			go func() {
				ctx, cancel := context.WithTimeout(context.Background(), 2*time.Second)
				defer cancel()
				if err := s.rateLimiter.RecordRequest(ctx, payload); err != nil {
					s.logger.Warn("failed to record gateway request log", "request_id", requestID, "error", err)
				}
			}()
		}
	})
}

type statusRecorder struct {
	http.ResponseWriter
	statusCode int
}

func (r *statusRecorder) WriteHeader(statusCode int) {
	r.statusCode = statusCode
	r.ResponseWriter.WriteHeader(statusCode)
}

func writeJSON(w http.ResponseWriter, statusCode int, payload any) {
	w.Header().Set("Content-Type", "application/json")
	w.WriteHeader(statusCode)
	_ = json.NewEncoder(w).Encode(payload)
}

func generateRequestID() string {
	buf := make([]byte, 12)
	if _, err := rand.Read(buf); err != nil {
		return "req-fallback"
	}
	return hex.EncodeToString(buf)
}

func extractGatewayAPIKey(r *http.Request) string {
	// X-API-Key takes precedence if both supported headers are present.
	if key := strings.TrimSpace(r.Header.Get("X-API-Key")); key != "" {
		return key
	}
	authorization := strings.TrimSpace(r.Header.Get("Authorization"))
	if strings.HasPrefix(strings.ToLower(authorization), "bearer ") {
		key := strings.TrimSpace(authorization[len("Bearer "):])
		if strings.HasPrefix(key, "gg_") {
			return key
		}
	}
	return ""
}

func sha256Hex(value string) string {
	sum := sha256.Sum256([]byte(value))
	return hex.EncodeToString(sum[:])
}
