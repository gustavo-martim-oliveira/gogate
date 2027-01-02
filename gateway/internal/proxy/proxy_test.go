package proxy

import (
	"encoding/json"
	"io"
	"net/http"
	"net/http/httptest"
	"strings"
	"sync/atomic"
	"testing"
	"time"

	"github.com/gustavo-martim-oliveira/gogate/gateway/internal/observability"
	"github.com/gustavo-martim-oliveira/gogate/gateway/internal/router"
)

func TestReverseProxyPreservesMethodQueryBodyHeadersAndStatus(t *testing.T) {
	var capturedMethod string
	var capturedPath string
	var capturedQuery string
	var capturedBody string
	var capturedCustomHeader string
	var capturedForwardedHost string
	var capturedHopHeader string
	var capturedSpoofedGoGate string

	upstream := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		bodyBytes, _ := io.ReadAll(r.Body)
		capturedMethod = r.Method
		capturedPath = r.URL.Path
		capturedQuery = r.URL.RawQuery
		capturedBody = string(bodyBytes)
		capturedCustomHeader = r.Header.Get("X-Client-Trace")
		capturedForwardedHost = r.Header.Get("X-Forwarded-Host")
		capturedHopHeader = r.Header.Get("X-Hop-Secret")
		capturedSpoofedGoGate = r.Header.Get("X-GoGate-Route")

		w.Header().Set("Connection", "X-Upstream-Hop")
		w.Header().Set("X-Upstream-Hop", "should-be-stripped")
		w.Header().Set("X-Upstream-Result", "ok")
		w.WriteHeader(http.StatusCreated)
		_, _ = w.Write([]byte(`{"created":true}`))
	}))
	defer upstream.Close()

	logger := observability.NewLogger("error", io.Discard)
	handler := New(Options{
		Timeout:               2 * time.Second,
		AllowPrivateUpstreams: true,
	}, logger)

	req := httptest.NewRequest(http.MethodPost, "http://gateway.local/api/orders/99?expand=items&page=2", strings.NewReader(`{"amount":50}`))
	req.Header.Set("X-Client-Trace", "abc-123")
	req.Header.Set("Connection", "X-Hop-Secret")
	req.Header.Set("X-Hop-Secret", "drop-me")
	req.Header.Set("X-GoGate-Route", "spoofed-route")

	rec := httptest.NewRecorder()
	match := router.MatchResult{
		Route: router.Route{
			ID:          "r-orders",
			Name:        "orders-route",
			UpstreamURL: upstream.URL,
		},
		ForwardPath: "/99",
	}

	handler.Forward(rec, req, match, "req-test-1")

	if rec.Code != http.StatusCreated {
		t.Fatalf("expected status 201, got %d", rec.Code)
	}
	if rec.Body.String() != `{"created":true}` {
		t.Fatalf("unexpected body: %s", rec.Body.String())
	}
	if rec.Header().Get("X-Upstream-Result") != "ok" {
		t.Fatal("expected upstream response header to be preserved")
	}
	if rec.Header().Get("X-Upstream-Hop") != "" {
		t.Fatal("expected hop-by-hop response header to be stripped")
	}

	if capturedMethod != http.MethodPost {
		t.Fatalf("expected POST, got %s", capturedMethod)
	}
	if capturedPath != "/99" {
		t.Fatalf("expected path /99, got %s", capturedPath)
	}
	if capturedQuery != "expand=items&page=2" {
		t.Fatalf("expected query expand=items&page=2, got %s", capturedQuery)
	}
	if capturedBody != `{"amount":50}` {
		t.Fatalf("unexpected upstream body: %s", capturedBody)
	}
	if capturedCustomHeader != "abc-123" {
		t.Fatalf("expected X-Client-Trace preserved, got %q", capturedCustomHeader)
	}
	if capturedForwardedHost != "gateway.local" {
		t.Fatalf("expected X-Forwarded-Host gateway.local, got %q", capturedForwardedHost)
	}
	if capturedHopHeader != "" {
		t.Fatalf("expected hop-by-hop request header stripped, got %q", capturedHopHeader)
	}
	if capturedSpoofedGoGate != "orders-route" {
		t.Fatalf("expected X-GoGate-Route overwritten to orders-route, got %q", capturedSpoofedGoGate)
	}
}

func TestReverseProxyFailsOverForIdempotentGet(t *testing.T) {
	primary := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.WriteHeader(http.StatusBadGateway)
	}))
	defer primary.Close()
	secondary := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "application/json")
		w.WriteHeader(http.StatusOK)
		_, _ = w.Write([]byte(`{"destination":"secondary"}`))
	}))
	defer secondary.Close()

	logger := observability.NewLogger("error", io.Discard)
	handler := New(Options{
		Timeout:               2 * time.Second,
		AllowPrivateUpstreams: true,
		FailOnUpstream5xx:     true,
	}, logger)

	req := httptest.NewRequest(http.MethodGet, "http://gateway.local/api/users/42", nil)
	rec := httptest.NewRecorder()
	match := router.MatchResult{
		Route: router.Route{
			ID:           "users-route",
			Name:         "users",
			UpstreamID:   "1",
			UpstreamURL:  primary.URL,
			UpstreamURLs: []string{primary.URL, secondary.URL},
		},
		ForwardPath: "/42",
	}

	handler.Forward(rec, req, match, "req-failover")

	if rec.Code != http.StatusOK {
		t.Fatalf("expected failover to return 200, got %d", rec.Code)
	}
	if rec.Body.String() != `{"destination":"secondary"}` {
		t.Fatalf("unexpected failover body: %s", rec.Body.String())
	}
}

func TestReverseProxyDoesNotFailOverOn5xxWhenDisabled(t *testing.T) {
	var secondaryRequests atomic.Int32
	primary := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.WriteHeader(http.StatusBadGateway)
	}))
	defer primary.Close()
	secondary := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		secondaryRequests.Add(1)
		w.WriteHeader(http.StatusOK)
	}))
	defer secondary.Close()

	handler := New(Options{
		Timeout:               time.Second,
		AllowPrivateUpstreams: true,
		FailOnUpstream5xx:     false,
	}, observability.NewLogger("error", io.Discard))
	req := httptest.NewRequest(http.MethodGet, "http://gateway.local/test", nil)
	rec := httptest.NewRecorder()
	match := router.MatchResult{
		Route: router.Route{
			Name:         "test",
			UpstreamURL:  primary.URL,
			UpstreamURLs: []string{primary.URL, secondary.URL},
		},
		ForwardPath: "/test",
	}

	handler.Forward(rec, req, match, "req-no-retry")
	if rec.Code != http.StatusBadGateway {
		t.Fatalf("expected upstream 502 to pass through, got %d", rec.Code)
	}
	if got := secondaryRequests.Load(); got != 0 {
		t.Fatalf("expected no failover to secondary, got %d requests", got)
	}
}

func TestReverseProxyTimeoutReturns504(t *testing.T) {
	upstream := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		time.Sleep(150 * time.Millisecond)
		w.WriteHeader(http.StatusOK)
	}))
	defer upstream.Close()

	logger := observability.NewLogger("error", io.Discard)
	handler := New(Options{
		Timeout:               30 * time.Millisecond,
		AllowPrivateUpstreams: true,
	}, logger)

	req := httptest.NewRequest(http.MethodGet, "http://gateway.local/slow", nil)
	rec := httptest.NewRecorder()
	match := router.MatchResult{
		Route:       router.Route{Name: "slow-route", UpstreamURL: upstream.URL},
		ForwardPath: "/slow",
	}

	handler.Forward(rec, req, match, "req-timeout")

	if rec.Code != http.StatusGatewayTimeout {
		t.Fatalf("expected 504 Gateway Timeout, got %d", rec.Code)
	}

	var payload map[string]string
	if err := json.Unmarshal(rec.Body.Bytes(), &payload); err != nil {
		t.Fatalf("decode error json: %v", err)
	}
	if payload["code"] != "gateway_timeout" {
		t.Fatalf("expected code gateway_timeout, got %q", payload["code"])
	}
}

func TestReverseProxyBlocksLoopbackWhenPrivateDisallowed(t *testing.T) {
	upstream := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.WriteHeader(http.StatusOK)
	}))
	defer upstream.Close()

	logger := observability.NewLogger("error", io.Discard)
	handler := New(Options{
		Timeout:               2 * time.Second,
		AllowPrivateUpstreams: false,
	}, logger)

	req := httptest.NewRequest(http.MethodGet, "http://gateway.local/secret", nil)
	rec := httptest.NewRecorder()
	match := router.MatchResult{
		Route:       router.Route{Name: "ssrf-route", UpstreamURL: upstream.URL},
		ForwardPath: "/secret",
	}

	handler.Forward(rec, req, match, "req-ssrf")

	if rec.Code != http.StatusBadGateway {
		t.Fatalf("expected 502 Bad Gateway when SSRF blocks loopback, got %d", rec.Code)
	}
}
