package server

import (
	"context"
	"crypto/sha256"
	"encoding/json"
	"fmt"
	"io"
	"net/http"
	"net/http/httptest"
	"strings"
	"sync/atomic"
	"testing"
	"time"

	"github.com/gustavo-martim-oliveira/gogate/gateway/internal/config"
	"github.com/gustavo-martim-oliveira/gogate/gateway/internal/controlplane"
	"github.com/gustavo-martim-oliveira/gogate/gateway/internal/observability"
	"github.com/gustavo-martim-oliveira/gogate/gateway/internal/proxy"
	"github.com/gustavo-martim-oliveira/gogate/gateway/internal/router"
)

func testConfig() config.Config {
	return config.Config{
		Port:                  8080,
		ReadTimeout:           5 * time.Second,
		WriteTimeout:          5 * time.Second,
		IdleTimeout:           10 * time.Second,
		ShutdownTimeout:       5 * time.Second,
		ProxyTimeout:          2 * time.Second,
		MaxBodyBytes:          64,
		SyncInterval:          30 * time.Second,
		AllowPrivateUpstreams: true,
	}
}

func newAPIKeyTestServer(t *testing.T, routeRequiresKey, upstreamRequiresKey bool, keys []controlplane.RemoteAPIKey) (*Server, *atomic.Int32) {
	t.Helper()

	var upstreamRequests atomic.Int32
	upstream := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		upstreamRequests.Add(1)
		_ = json.NewEncoder(w).Encode(map[string]string{
			"api_key":       r.Header.Get("X-API-Key"),
			"authorization": r.Header.Get("Authorization"),
		})
	}))
	t.Cleanup(upstream.Close)

	controlPlane := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "application/json")
		_ = json.NewEncoder(w).Encode(controlplane.RemoteConfig{
			Version: "api-key-test",
			Routes: []controlplane.RemoteRoute{{
				ID: 1, Name: "api-key-route", Path: "/api/test", Methods: []string{"GET"},
				UpstreamID: 1, IsActive: true, RequireAPIKey: routeRequiresKey,
			}},
			Upstreams: []controlplane.RemoteUpstream{{
				ID: 1, Name: "api-key-upstream", IsActive: true, RequireAPIKey: upstreamRequiresKey,
				Targets: []controlplane.RemoteTarget{{ID: 1, URL: upstream.URL, Weight: 1, IsHealthy: true}},
			}},
			APIKeys: keys,
		})
	}))
	t.Cleanup(controlPlane.Close)

	logger := observability.NewLogger("error", io.Discard)
	rtr := router.New()
	syncer := controlplane.NewSyncer(controlPlane.URL, "internal-test-token", time.Second, rtr, logger)
	if err := syncer.SyncOnce(context.Background()); err != nil {
		t.Fatalf("sync test configuration: %v", err)
	}

	handler := proxy.New(proxy.Options{Timeout: time.Second, AllowPrivateUpstreams: true}, logger)
	srv := New(testConfig(), logger, rtr, handler)
	srv.SetControlPlane(syncer)

	return srv, &upstreamRequests
}

func testRemoteAPIKey(key string, expiresAt *string, active, clientActive bool) controlplane.RemoteAPIKey {
	hash := sha256.Sum256([]byte(key))
	return controlplane.RemoteAPIKey{
		ID:             7,
		APIClientID:    42,
		ClientName:     "integration-client",
		ClientIsActive: clientActive,
		KeyHash:        fmt.Sprintf("%x", hash),
		IsActive:       active,
		ExpiresAt:      expiresAt,
	}
}

func TestAuthenticateAPIKeyAddsClientIdentityToRequestContext(t *testing.T) {
	const key = "gg_client-context"
	record := testRemoteAPIKey(key, nil, true, true)
	snapshot, err := controlplane.BuildSnapshot(controlplane.RemoteConfig{
		Version: "client-context",
		APIKeys: []controlplane.RemoteAPIKey{record},
	})
	if err != nil {
		t.Fatalf("build test snapshot: %v", err)
	}

	req := httptest.NewRequest(http.MethodGet, "/api/test", nil)
	req.Header.Set("X-API-Key", key)
	authenticated, _, authErr := authenticateAPIKey(req, snapshot, true)
	if authErr != nil {
		t.Fatalf("authenticate API key: %v", authErr)
	}

	client, ok := APIClientFromContext(authenticated.Context())
	if !ok || client.ID != record.APIClientID || client.Name != record.ClientName || client.APIKeyID != record.ID {
		t.Fatalf("authenticated client context not populated: %+v, present=%t", client, ok)
	}
}

func TestHealthAndReadyEndpoints(t *testing.T) {
	logger := observability.NewLogger("error", io.Discard)
	rtr := router.New()
	px := proxy.New(proxy.Options{Timeout: 2 * time.Second, AllowPrivateUpstreams: true}, logger)
	srv := New(testConfig(), logger, rtr, px)

	req := httptest.NewRequest(http.MethodGet, "/health", nil)
	rec := httptest.NewRecorder()
	srv.Handler().ServeHTTP(rec, req)

	if rec.Code != http.StatusOK {
		t.Fatalf("expected 200 on /health, got %d", rec.Code)
	}
	if rec.Header().Get("X-Request-ID") == "" {
		t.Fatal("expected X-Request-ID header to be set")
	}

	var body map[string]string
	if err := json.Unmarshal(rec.Body.Bytes(), &body); err != nil {
		t.Fatalf("failed to decode /health json: %v", err)
	}
	if body["status"] != "ok" {
		t.Fatalf("expected status ok, got %q", body["status"])
	}

	readyReq := httptest.NewRequest(http.MethodGet, "/ready", nil)
	readyRec := httptest.NewRecorder()
	srv.Handler().ServeHTTP(readyRec, readyReq)
	if readyRec.Code != http.StatusOK {
		t.Fatalf("expected 200 on /ready when ready, got %d", readyRec.Code)
	}

	srv.SetReady(false)
	notReadyRec := httptest.NewRecorder()
	srv.Handler().ServeHTTP(notReadyRec, readyReq)
	if notReadyRec.Code != http.StatusServiceUnavailable {
		t.Fatalf("expected 503 on /ready when not ready, got %d", notReadyRec.Code)
	}
}

func TestRequestIDPreservation(t *testing.T) {
	logger := observability.NewLogger("error", io.Discard)
	rtr := router.New()
	px := proxy.New(proxy.Options{Timeout: 2 * time.Second, AllowPrivateUpstreams: true}, logger)
	srv := New(testConfig(), logger, rtr, px)

	req := httptest.NewRequest(http.MethodGet, "/health", nil)
	req.Header.Set("X-Request-ID", "custom-trace-123")
	rec := httptest.NewRecorder()
	srv.Handler().ServeHTTP(rec, req)

	if got := rec.Header().Get("X-Request-ID"); got != "custom-trace-123" {
		t.Fatalf("expected preserved request id custom-trace-123, got %q", got)
	}
}

func TestAPIKeyRejectionAndMetrics(t *testing.T) {
	controlPlane := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		validKeyHash := sha256.Sum256([]byte("gg_valid"))
		_ = json.NewEncoder(w).Encode(controlplane.RemoteConfig{
			Version: "test-version",
			Routes: []controlplane.RemoteRoute{{
				ID: 1, Name: "secure", Path: "/secure/*", Methods: []string{"GET"},
				UpstreamID: 1, StripPrefix: true, IsActive: true,
			}},
			Upstreams: []controlplane.RemoteUpstream{{
				ID: 1, Name: "secure-upstream", IsActive: true,
				Targets: []controlplane.RemoteTarget{{ID: 1, URL: "http://127.0.0.1:1", Weight: 1, IsHealthy: true}},
			}},
			APIKeys: []controlplane.RemoteAPIKey{{
				ID: 1, APIClientID: 1, ClientName: "test", ClientIsActive: true,
				KeyHash: fmt.Sprintf("%x", validKeyHash), IsActive: true,
			}},
		})
	}))
	defer controlPlane.Close()

	logger := observability.NewLogger("error", io.Discard)
	rtr := router.New()
	syncer := controlplane.NewSyncer(controlPlane.URL, "secret", time.Second, rtr, logger)
	if err := syncer.SyncOnce(context.Background()); err != nil {
		t.Fatalf("failed to sync test snapshot: %v", err)
	}

	px := proxy.New(proxy.Options{Timeout: 2 * time.Second, AllowPrivateUpstreams: true}, logger)
	srv := New(testConfig(), logger, rtr, px)
	srv.SetControlPlane(syncer)

	req := httptest.NewRequest(http.MethodGet, "/secure/test", nil)
	req.Header.Set("X-API-Key", "gg_invalid")
	rec := httptest.NewRecorder()
	srv.Handler().ServeHTTP(rec, req)
	if rec.Code != http.StatusUnauthorized {
		t.Fatalf("expected invalid API key to return 401, got %d", rec.Code)
	}

	metricsReq := httptest.NewRequest(http.MethodGet, "/metrics", nil)
	metricsRec := httptest.NewRecorder()
	srv.Handler().ServeHTTP(metricsRec, metricsReq)
	if metricsRec.Code != http.StatusOK {
		t.Fatalf("expected metrics 200, got %d", metricsRec.Code)
	}
	if !strings.Contains(metricsRec.Body.String(), "gogate_requests_total") {
		t.Fatalf("metrics payload missing gogate_requests_total")
	}
}

func TestAPIKeyPolicyIsInheritedAndBlocksUnauthenticatedRequestsBeforeProxy(t *testing.T) {
	for _, test := range []struct {
		name                string
		routeRequiresKey    bool
		upstreamRequiresKey bool
		wantStatus          int
		wantCode            string
	}{
		{name: "public upstream and route", wantStatus: http.StatusOK},
		{name: "route protection", routeRequiresKey: true, wantStatus: http.StatusUnauthorized, wantCode: "api_key_required"},
		{name: "inherited upstream protection", upstreamRequiresKey: true, wantStatus: http.StatusUnauthorized, wantCode: "api_key_required"},
		{name: "both protections", routeRequiresKey: true, upstreamRequiresKey: true, wantStatus: http.StatusUnauthorized, wantCode: "api_key_required"},
	} {
		t.Run(test.name, func(t *testing.T) {
			srv, upstreamRequests := newAPIKeyTestServer(t, test.routeRequiresKey, test.upstreamRequiresKey, nil)
			req := httptest.NewRequest(http.MethodGet, "/api/test", nil)
			req.Header.Set("X-Request-ID", "auth-test-request")
			rec := httptest.NewRecorder()

			srv.Handler().ServeHTTP(rec, req)

			if rec.Code != test.wantStatus {
				t.Fatalf("expected status %d, got %d: %s", test.wantStatus, rec.Code, rec.Body.String())
			}
			if test.wantCode != "" {
				var body map[string]string
				if err := json.Unmarshal(rec.Body.Bytes(), &body); err != nil {
					t.Fatalf("decode authentication response: %v", err)
				}
				if body["code"] != test.wantCode || body["request_id"] != "auth-test-request" {
					t.Fatalf("unexpected authentication response: %+v", body)
				}
				if upstreamRequests.Load() != 0 {
					t.Fatal("unauthenticated request reached the upstream handler")
				}
			} else if upstreamRequests.Load() != 1 {
				t.Fatalf("expected public request to reach upstream once, got %d", upstreamRequests.Load())
			}
		})
	}
}

func TestAPIKeyValidationSupportsBothHeadersAndDoesNotForwardCredential(t *testing.T) {
	const validKey = "gg_valid-auth-key"
	key := testRemoteAPIKey(validKey, nil, true, true)

	for _, test := range []struct {
		name          string
		apiKeyHeader  string
		authorization string
	}{
		{name: "X-API-Key", apiKeyHeader: validKey},
		{name: "Bearer", authorization: "Bearer " + validKey},
		{name: "X-API-Key takes precedence", apiKeyHeader: validKey, authorization: "Bearer gg_other-key"},
	} {
		t.Run(test.name, func(t *testing.T) {
			srv, upstreamRequests := newAPIKeyTestServer(t, false, true, []controlplane.RemoteAPIKey{key})
			req := httptest.NewRequest(http.MethodGet, "/api/test", nil)
			if test.apiKeyHeader != "" {
				req.Header.Set("X-API-Key", test.apiKeyHeader)
			}
			if test.authorization != "" {
				req.Header.Set("Authorization", test.authorization)
			}
			rec := httptest.NewRecorder()

			srv.Handler().ServeHTTP(rec, req)

			if rec.Code != http.StatusOK {
				t.Fatalf("expected valid key to pass, got %d: %s", rec.Code, rec.Body.String())
			}
			if upstreamRequests.Load() != 1 {
				t.Fatalf("expected authenticated request to reach upstream, got %d", upstreamRequests.Load())
			}
			var forwardedHeaders map[string]string
			if err := json.Unmarshal(rec.Body.Bytes(), &forwardedHeaders); err != nil {
				t.Fatalf("decode upstream response: %v", err)
			}
			if forwardedHeaders["api_key"] != "" || forwardedHeaders["authorization"] != "" {
				t.Fatalf("API key was forwarded to upstream: %+v", forwardedHeaders)
			}
		})
	}
}

func TestInvalidExpiredRevokedAndDisabledClientKeysAreRejected(t *testing.T) {
	expiredAt := time.Now().Add(-time.Minute).UTC().Format(time.RFC3339)
	for _, test := range []struct {
		name       string
		requestKey string
		records    []controlplane.RemoteAPIKey
		wantCode   string
	}{
		{name: "invalid key", requestKey: "gg_not-valid", records: []controlplane.RemoteAPIKey{testRemoteAPIKey("gg_another", nil, true, true)}, wantCode: "invalid_api_key"},
		{name: "expired key", requestKey: "gg_expired", records: []controlplane.RemoteAPIKey{testRemoteAPIKey("gg_expired", &expiredAt, true, true)}, wantCode: "expired_api_key"},
		{name: "revoked key", requestKey: "gg_revoked", records: []controlplane.RemoteAPIKey{testRemoteAPIKey("gg_revoked", nil, false, true)}, wantCode: "invalid_api_key"},
		{name: "disabled client", requestKey: "gg_disabled-client", records: []controlplane.RemoteAPIKey{testRemoteAPIKey("gg_disabled-client", nil, true, false)}, wantCode: "invalid_api_key"},
	} {
		t.Run(test.name, func(t *testing.T) {
			srv, upstreamRequests := newAPIKeyTestServer(t, true, false, test.records)
			req := httptest.NewRequest(http.MethodGet, "/api/test", nil)
			req.Header.Set("X-API-Key", test.requestKey)
			req.Header.Set("X-Request-ID", "rejected-key")
			rec := httptest.NewRecorder()

			srv.Handler().ServeHTTP(rec, req)

			if rec.Code != http.StatusUnauthorized {
				t.Fatalf("expected 401 for %s, got %d", test.name, rec.Code)
			}
			var body map[string]string
			if err := json.Unmarshal(rec.Body.Bytes(), &body); err != nil {
				t.Fatalf("decode authentication response: %v", err)
			}
			if body["code"] != test.wantCode || body["request_id"] != "rejected-key" {
				t.Fatalf("unexpected error response: %+v", body)
			}
			if upstreamRequests.Load() != 0 {
				t.Fatal("rejected API key reached the upstream handler")
			}
		})
	}
}

func TestRevocationTakesEffectAfterSnapshotRefresh(t *testing.T) {
	const validKey = "gg_key-to-revoke"
	hash := sha256.Sum256([]byte(validKey))
	remote := controlplane.RemoteConfig{
		Version: "active-snapshot",
		Routes: []controlplane.RemoteRoute{{
			ID: 1, Name: "revocation-route", Path: "/api/revoke", Methods: []string{"GET"},
			UpstreamID: 1, IsActive: true, RequireAPIKey: true,
		}},
		Upstreams: []controlplane.RemoteUpstream{{
			ID: 1, Name: "protected", IsActive: true, Targets: []controlplane.RemoteTarget{{
				ID: 1, URL: "http://127.0.0.1:1", Weight: 1, IsHealthy: true,
			}},
		}},
		APIKeys: []controlplane.RemoteAPIKey{{
			ID: 7, APIClientID: 42, ClientName: "client", ClientIsActive: true,
			KeyHash: fmt.Sprintf("%x", hash), IsActive: true,
		}},
	}
	controlPlane := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "application/json")
		_ = json.NewEncoder(w).Encode(remote)
	}))
	defer controlPlane.Close()

	logger := observability.NewLogger("error", io.Discard)
	rtr := router.New()
	syncer := controlplane.NewSyncer(controlPlane.URL, "token", time.Second, rtr, logger)
	if err := syncer.SyncOnce(context.Background()); err != nil {
		t.Fatalf("sync initial snapshot: %v", err)
	}
	srv := New(testConfig(), logger, rtr, proxy.New(proxy.Options{
		Timeout: time.Second, AllowPrivateUpstreams: true,
	}, logger))
	srv.SetControlPlane(syncer)

	request := httptest.NewRequest(http.MethodGet, "/api/revoke", nil)
	request.Header.Set("X-API-Key", validKey)
	rec := httptest.NewRecorder()
	srv.Handler().ServeHTTP(rec, request)
	if rec.Code != http.StatusBadGateway {
		t.Fatalf("expected valid key to pass authentication before unreachable upstream, got %d", rec.Code)
	}

	remote.Version = "revoked-snapshot"
	remote.APIKeys = nil
	if err := syncer.SyncOnce(context.Background()); err != nil {
		t.Fatalf("sync revoked snapshot: %v", err)
	}

	revokedRequest := httptest.NewRequest(http.MethodGet, "/api/revoke", nil)
	revokedRequest.Header.Set("X-API-Key", validKey)
	revokedRec := httptest.NewRecorder()
	srv.Handler().ServeHTTP(revokedRec, revokedRequest)
	if revokedRec.Code != http.StatusUnauthorized {
		t.Fatalf("expected revoked key to fail after snapshot refresh, got %d", revokedRec.Code)
	}
}

func TestEndToEndRoutingAndReverseProxy(t *testing.T) {
	upstream := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		body, _ := io.ReadAll(r.Body)
		w.Header().Set("Content-Type", "application/json")
		w.WriteHeader(http.StatusOK)
		_ = json.NewEncoder(w).Encode(map[string]string{
			"method":     r.Method,
			"path":       r.URL.Path,
			"query":      r.URL.RawQuery,
			"body":       string(body),
			"request_id": r.Header.Get("X-Request-ID"),
			"route":      r.Header.Get("X-GoGate-Route"),
		})
	}))
	defer upstream.Close()

	logger := observability.NewLogger("error", io.Discard)
	rtr := router.New()
	if err := rtr.UpdateRoutes([]router.Route{
		{
			ID:          "users-1",
			Name:        "users-service",
			Path:        "/api/users/*",
			Methods:     []string{"GET", "POST"},
			UpstreamID:  "u1",
			UpstreamURL: upstream.URL,
			StripPrefix: true,
			IsActive:    true,
		},
	}); err != nil {
		t.Fatalf("failed to update routes: %v", err)
	}

	px := proxy.New(proxy.Options{Timeout: 2 * time.Second, AllowPrivateUpstreams: true}, logger)
	srv := New(testConfig(), logger, rtr, px)

	// 1. Successful proxied GET request.
	req := httptest.NewRequest(http.MethodGet, "/api/users/42?active=true", nil)
	rec := httptest.NewRecorder()
	srv.Handler().ServeHTTP(rec, req)
	if rec.Code != http.StatusOK {
		t.Fatalf("expected 200, got %d (%s)", rec.Code, rec.Body.String())
	}
	var echoed map[string]string
	if err := json.Unmarshal(rec.Body.Bytes(), &echoed); err != nil {
		t.Fatalf("decode echoed json: %v", err)
	}
	if echoed["path"] != "/42" || echoed["query"] != "active=true" || echoed["route"] != "users-service" {
		t.Fatalf("unexpected proxied payload: %+v", echoed)
	}

	// 2. Unmatched route returns 404.
	notFoundReq := httptest.NewRequest(http.MethodGet, "/api/unknown", nil)
	notFoundRec := httptest.NewRecorder()
	srv.Handler().ServeHTTP(notFoundRec, notFoundReq)
	if notFoundRec.Code != http.StatusNotFound {
		t.Fatalf("expected 404, got %d", notFoundRec.Code)
	}

	// 3. Disallowed method returns 405 with Allow header.
	methodReq := httptest.NewRequest(http.MethodDelete, "/api/users/42", nil)
	methodRec := httptest.NewRecorder()
	srv.Handler().ServeHTTP(methodRec, methodReq)
	if methodRec.Code != http.StatusMethodNotAllowed {
		t.Fatalf("expected 405, got %d", methodRec.Code)
	}
	if methodRec.Header().Get("Allow") != "GET, POST" {
		t.Fatalf("expected Allow header 'GET, POST', got %q", methodRec.Header().Get("Allow"))
	}

	// 4. Oversized payload returns 413.
	oversizedBody := strings.Repeat("a", 128)
	largeReq := httptest.NewRequest(http.MethodPost, "/api/users/42", strings.NewReader(oversizedBody))
	largeRec := httptest.NewRecorder()
	srv.Handler().ServeHTTP(largeRec, largeReq)
	if largeRec.Code != http.StatusRequestEntityTooLarge {
		t.Fatalf("expected 413 Payload Too Large, got %d (%s)", largeRec.Code, largeRec.Body.String())
	}
}
