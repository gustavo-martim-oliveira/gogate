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
	"sync"
	"sync/atomic"
	"testing"
	"time"

	"github.com/gustavo-martim-oliveira/gogate/gateway/internal/controlplane"
	"github.com/gustavo-martim-oliveira/gogate/gateway/internal/observability"
	"github.com/gustavo-martim-oliveira/gogate/gateway/internal/proxy"
	"github.com/gustavo-martim-oliveira/gogate/gateway/internal/router"
)

const authorizationTestKey = "gg_authorization-key"

type authorizationTestHarness struct {
	server           *Server
	syncer           *controlplane.Syncer
	remote           controlplane.RemoteConfig
	version          int64
	mu               sync.Mutex
	upstreamRequests atomic.Int32
}

func newAuthorizationTestHarness(t *testing.T, requireKey bool) *authorizationTestHarness {
	t.Helper()

	harness := &authorizationTestHarness{}
	upstream := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		harness.upstreamRequests.Add(1)
		w.WriteHeader(http.StatusOK)
		_, _ = w.Write([]byte(`{"ok":true}`))
	}))
	t.Cleanup(upstream.Close)

	hash := sha256.Sum256([]byte(authorizationTestKey))
	harness.remote = controlplane.RemoteConfig{
		Version: "authz-v1",
		Routes: []controlplane.RemoteRoute{
			{ID: 100, Name: "orders-read", Path: "/api/orders/*", Methods: []string{"GET"}, UpstreamID: 1, IsActive: true, RequireAPIKey: requireKey},
			{ID: 101, Name: "orders-item", Path: "/api/orders/{id}", Methods: []string{"GET"}, UpstreamID: 2, IsActive: true, RequireAPIKey: requireKey},
			{ID: 102, Name: "orders-write", Path: "/api/orders/*", Methods: []string{"POST"}, UpstreamID: 2, IsActive: true, RequireAPIKey: requireKey},
		},
		Upstreams: []controlplane.RemoteUpstream{
			{ID: 1, Name: "orders-primary", IsActive: true, Targets: []controlplane.RemoteTarget{{ID: 1, URL: upstream.URL, Weight: 1, IsHealthy: true}}},
			{ID: 2, Name: "orders-secondary", IsActive: true, Targets: []controlplane.RemoteTarget{{ID: 2, URL: upstream.URL, Weight: 1, IsHealthy: true}}},
		},
		APIKeys: []controlplane.RemoteAPIKey{{
			ID: 7, APIClientID: 42, ClientName: "partner-a", ClientIsActive: true,
			KeyHash: fmt.Sprintf("%x", hash), IsActive: true,
		}},
	}

	controlPlane := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		harness.mu.Lock()
		defer harness.mu.Unlock()
		w.Header().Set("Content-Type", "application/json")
		_ = json.NewEncoder(w).Encode(harness.remote)
	}))
	t.Cleanup(controlPlane.Close)

	logger := observability.NewLogger("error", io.Discard)
	rtr := router.New()
	harness.syncer = controlplane.NewSyncer(controlPlane.URL, "token", time.Second, rtr, logger)
	if err := harness.syncer.SyncOnce(context.Background()); err != nil {
		t.Fatalf("initial sync: %v", err)
	}
	harness.server = New(testConfig(), logger, rtr, proxy.New(proxy.Options{
		Timeout: time.Second, AllowPrivateUpstreams: true,
	}, logger))
	harness.server.SetControlPlane(harness.syncer)

	return harness
}

func (h *authorizationTestHarness) setClientPolicy(t *testing.T, policy *controlplane.RemoteClientPolicy) {
	t.Helper()
	h.mu.Lock()
	h.version++
	h.remote.Version = fmt.Sprintf("authz-policy-%d", h.version)
	if policy == nil {
		h.remote.ClientPolicies = nil
	} else {
		h.remote.ClientPolicies = []controlplane.RemoteClientPolicy{*policy}
	}
	h.mu.Unlock()
	if err := h.syncer.SyncOnce(context.Background()); err != nil {
		t.Fatalf("sync client policy: %v", err)
	}
}

func (h *authorizationTestHarness) request(method, path string) *httptest.ResponseRecorder {
	req := httptest.NewRequest(method, path, nil)
	req.Header.Set("X-API-Key", authorizationTestKey)
	req.Header.Set("X-Request-ID", "authz-request")
	rec := httptest.NewRecorder()
	h.server.Handler().ServeHTTP(rec, req)
	return rec
}

func int64Slice(values ...int64) *[]int64 {
	return &values
}

func stringSlice(values ...string) *[]string {
	return &values
}

func TestClientAuthorizationAbsentAndInactivePoliciesPreserveDefaultBehavior(t *testing.T) {
	harness := newAuthorizationTestHarness(t, true)

	for _, name := range []string{"absent", "inactive"} {
		t.Run(name, func(t *testing.T) {
			if name == "inactive" {
				harness.setClientPolicy(t, &controlplane.RemoteClientPolicy{
					APIClientID: 42, IsActive: false, AllowedMethods: stringSlice("DELETE"),
				})
			}
			rec := harness.request(http.MethodGet, "/api/orders/42")
			if rec.Code != http.StatusOK {
				t.Fatalf("expected allowed request, got %d: %s", rec.Code, rec.Body.String())
			}
		})
	}
}

func TestClientAuthorizationRestrictivePoliciesAndPathMatching(t *testing.T) {
	harness := newAuthorizationTestHarness(t, true)

	for _, test := range []struct {
		name       string
		policy     controlplane.RemoteClientPolicy
		method     string
		path       string
		wantStatus int
	}{
		{
			name:       "method allowed",
			policy:     controlplane.RemoteClientPolicy{APIClientID: 42, IsActive: true, AllowedMethods: stringSlice("GET")},
			method:     http.MethodGet,
			path:       "/api/orders/42",
			wantStatus: http.StatusOK,
		},
		{
			name:       "method denied",
			policy:     controlplane.RemoteClientPolicy{APIClientID: 42, IsActive: true, AllowedMethods: stringSlice("GET")},
			method:     http.MethodPost,
			path:       "/api/orders/42",
			wantStatus: http.StatusForbidden,
		},
		{
			name:       "exact path allowed",
			policy:     controlplane.RemoteClientPolicy{APIClientID: 42, IsActive: true, AllowedPaths: stringSlice("/api/orders/42")},
			method:     http.MethodGet,
			path:       "/api/orders/42",
			wantStatus: http.StatusOK,
		},
		{
			name:       "exact path denied",
			policy:     controlplane.RemoteClientPolicy{APIClientID: 42, IsActive: true, AllowedPaths: stringSlice("/api/orders/42")},
			method:     http.MethodGet,
			path:       "/api/orders/99",
			wantStatus: http.StatusForbidden,
		},
		{
			name:       "parameterized path allowed",
			policy:     controlplane.RemoteClientPolicy{APIClientID: 42, IsActive: true, AllowedPaths: stringSlice("/api/orders/{id}")},
			method:     http.MethodGet,
			path:       "/api/orders/99",
			wantStatus: http.StatusOK,
		},
		{
			name:       "wildcard path allowed",
			policy:     controlplane.RemoteClientPolicy{APIClientID: 42, IsActive: true, AllowedPaths: stringSlice("/api/orders/*")},
			method:     http.MethodGet,
			path:       "/api/orders/99/items",
			wantStatus: http.StatusOK,
		},
		{
			name:       "upstream allowed",
			policy:     controlplane.RemoteClientPolicy{APIClientID: 42, IsActive: true, AllowedUpstreamIDs: int64Slice(1)},
			method:     http.MethodGet,
			path:       "/api/orders/42",
			wantStatus: http.StatusOK,
		},
		{
			name:       "upstream denied",
			policy:     controlplane.RemoteClientPolicy{APIClientID: 42, IsActive: true, AllowedUpstreamIDs: int64Slice(1)},
			method:     http.MethodGet,
			path:       "/api/orders/42/extra",
			wantStatus: http.StatusForbidden,
		},
		{
			name:       "route allowed",
			policy:     controlplane.RemoteClientPolicy{APIClientID: 42, IsActive: true, AllowedRouteIDs: int64Slice(100)},
			method:     http.MethodGet,
			path:       "/api/orders/42/extra",
			wantStatus: http.StatusOK,
		},
		{
			name:       "route denied",
			policy:     controlplane.RemoteClientPolicy{APIClientID: 42, IsActive: true, AllowedRouteIDs: int64Slice(100)},
			method:     http.MethodGet,
			path:       "/api/orders/42",
			wantStatus: http.StatusForbidden,
		},
		{
			name: "cumulative dimensions deny when one fails",
			policy: controlplane.RemoteClientPolicy{
				APIClientID: 42, IsActive: true,
				AllowedUpstreamIDs: int64Slice(2),
				AllowedMethods:     stringSlice("GET"),
				AllowedPaths:       stringSlice("/api/orders/*"),
			},
			method:     http.MethodGet,
			path:       "/api/orders/42",
			wantStatus: http.StatusForbidden,
		},
		{
			name:       "explicit empty allowlist denies all",
			policy:     controlplane.RemoteClientPolicy{APIClientID: 42, IsActive: true, AllowedMethods: stringSlice()},
			method:     http.MethodGet,
			path:       "/api/orders/42",
			wantStatus: http.StatusForbidden,
		},
	} {
		t.Run(test.name, func(t *testing.T) {
			policy := test.policy
			harness.setClientPolicy(t, &policy)
			before := harness.upstreamRequests.Load()
			rec := harness.request(test.method, test.path)
			if rec.Code != test.wantStatus {
				t.Fatalf("expected %d, got %d: %s", test.wantStatus, rec.Code, rec.Body.String())
			}
			after := harness.upstreamRequests.Load()
			if test.wantStatus == http.StatusForbidden && after != before {
				t.Fatal("denied request reached the upstream")
			}
			if test.wantStatus == http.StatusOK && after != before+1 {
				t.Fatalf("allowed request did not reach upstream exactly once: before=%d after=%d", before, after)
			}
			if test.wantStatus == http.StatusForbidden {
				var body map[string]string
				if err := json.Unmarshal(rec.Body.Bytes(), &body); err != nil {
					t.Fatalf("decode denial response: %v", err)
				}
				if body["code"] != "client_policy_denied" || body["request_id"] != "authz-request" {
					t.Fatalf("unexpected denial response: %+v", body)
				}
			}
		})
	}
}

func TestClientAuthorizationPrecedenceAndInheritedProtection(t *testing.T) {
	harness := newAuthorizationTestHarness(t, true)

	// Permissive client policy cannot bypass route-level HTTP method restrictions.
	harness.setClientPolicy(t, &controlplane.RemoteClientPolicy{
		APIClientID: 42, IsActive: true, AllowedMethods: stringSlice("GET", "DELETE"),
	})
	rec := harness.request(http.MethodDelete, "/api/orders/42")
	if rec.Code != http.StatusMethodNotAllowed {
		t.Fatalf("expected route method precedence 405, got %d", rec.Code)
	}

	// Permissive client policy cannot bypass inherited upstream authentication.
	noKeyReq := httptest.NewRequest(http.MethodGet, "/api/orders/42", nil)
	noKeyRec := httptest.NewRecorder()
	harness.server.Handler().ServeHTTP(noKeyRec, noKeyReq)
	if noKeyRec.Code != http.StatusUnauthorized {
		t.Fatalf("expected inherited API key protection 401, got %d", noKeyRec.Code)
	}

	// Missing snapshot fails closed for authenticated requests.
	harness.syncer = controlplane.NewSyncer("http://127.0.0.1:1", "token", time.Second, router.New(), observability.NewLogger("error", io.Discard))
	harness.server.SetControlPlane(harness.syncer)
	unavailable := harness.request(http.MethodGet, "/api/orders/42")
	if unavailable.Code != http.StatusServiceUnavailable {
		t.Fatalf("expected fail-closed 503 when snapshot unavailable, got %d", unavailable.Code)
	}
}

func TestClientAuthorizationMetricsAndConcurrencyNoDuplication(t *testing.T) {
	harness := newAuthorizationTestHarness(t, true)
	harness.setClientPolicy(t, &controlplane.RemoteClientPolicy{
		APIClientID: 42, IsActive: true, AllowedPaths: stringSlice("/api/orders/42"),
	})

	const workers = 8
	const perWorker = 10
	var wg sync.WaitGroup
	for i := 0; i < workers; i++ {
		wg.Add(1)
		go func(worker int) {
			defer wg.Done()
			for j := 0; j < perWorker; j++ {
				if (worker+j)%2 == 0 {
					harness.request(http.MethodGet, "/api/orders/42")
				} else {
					harness.request(http.MethodGet, "/api/orders/99")
				}
			}
		}(i)
	}
	wg.Wait()

	expectedAuthenticated := uint64(workers * perWorker)
	expectedDenied := uint64(workers * perWorker / 2)
	if got := harness.server.clientAuthenticatedTotal.Load(); got != expectedAuthenticated {
		t.Fatalf("expected %d authenticated requests, got %d", expectedAuthenticated, got)
	}
	if got := harness.server.clientAuthorizationDenied.Load(); got != expectedDenied {
		t.Fatalf("expected %d denied requests, got %d", expectedDenied, got)
	}
	if got := harness.upstreamRequests.Load(); got != int32(expectedAuthenticated-expectedDenied) {
		t.Fatalf("expected %d upstream requests, got %d", expectedAuthenticated-expectedDenied, got)
	}

	metricsRec := httptest.NewRecorder()
	harness.server.Handler().ServeHTTP(metricsRec, httptest.NewRequest(http.MethodGet, "/metrics", nil))
	body := metricsRec.Body.String()
	for _, metric := range []string{
		"gogate_client_authenticated_requests_total " + fmt.Sprintf("%d", expectedAuthenticated),
		"gogate_client_authorization_denied_total " + fmt.Sprintf("%d", expectedDenied),
		`gogate_client_requests_by_status_class_total{class="2xx"} ` + fmt.Sprintf("%d", expectedAuthenticated-expectedDenied),
		`gogate_client_requests_by_status_class_total{class="4xx"} ` + fmt.Sprintf("%d", expectedDenied),
	} {
		if !strings.Contains(body, metric) {
			t.Fatalf("metrics missing %q", metric)
		}
	}
	if strings.Contains(body, "api_client_id=") || strings.Contains(body, "api_key=") || strings.Contains(body, "ip_address=") {
		t.Fatal("metrics must not expose high-cardinality client/key/IP labels")
	}
}
