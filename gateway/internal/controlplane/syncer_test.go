package controlplane

import (
	"context"
	"encoding/json"
	"io"
	"net/http"
	"net/http/httptest"
	"sync"
	"sync/atomic"
	"testing"
	"time"

	"github.com/gustavo-martim-oliveira/gogate/gateway/internal/observability"
	"github.com/gustavo-martim-oliveira/gogate/gateway/internal/router"
)

func sampleRemoteConfig(version, targetURL string) RemoteConfig {
	return RemoteConfig{
		Version:             version,
		GeneratedAt:         time.Now().UTC().Format(time.RFC3339),
		SyncIntervalSeconds: 30,
		Upstreams: []RemoteUpstream{
			{
				ID:        1,
				Name:      "users-upstream",
				Algorithm: "round_robin",
				IsActive:  true,
				Targets: []RemoteTarget{
					{ID: 10, URL: targetURL, Weight: 1, IsHealthy: true},
				},
			},
		},
		Routes: []RemoteRoute{
			{
				ID:          100,
				Name:        "users-api",
				Path:        "/api/users/*",
				Methods:     []string{"GET", "POST"},
				UpstreamID:  1,
				StripPrefix: true,
				IsActive:    true,
			},
		},
		RateLimitPolicies: []RemoteRateLimitPolicy{
			{ID: 5, Name: "standard", MaxRequests: 100, WindowSeconds: 60, IsActive: true},
		},
		APIKeys: []RemoteAPIKey{
			{
				ID:             7,
				APIClientID:    3,
				ClientName:     "partner-a",
				ClientIsActive: true,
				KeyHash:        "abc123hash",
				IsActive:       true,
			},
		},
	}
}

func TestSyncerUpdatesAndPreservesLastValidSnapshotOnFailure(t *testing.T) {
	var failNext atomic.Bool
	var version atomic.Value
	version.Store("v1")

	server := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if r.Header.Get("Authorization") != "Bearer secret-token" {
			w.WriteHeader(http.StatusUnauthorized)
			return
		}
		if failNext.Load() {
			w.WriteHeader(http.StatusInternalServerError)
			return
		}

		v := version.Load().(string)
		payload := sampleRemoteConfig(v, "http://127.0.0.1:9001")
		if v == "v2" {
			payload.Routes[0].Path = "/api/v2/users/*"
		}

		w.Header().Set("Content-Type", "application/json")
		_ = json.NewEncoder(w).Encode(payload)
	}))
	defer server.Close()

	logger := observability.NewLogger("error", io.Discard)
	rtr := router.New()
	syncer := NewSyncer(server.URL, "secret-token", 5*time.Second, rtr, logger)

	if err := syncer.SyncOnce(context.Background()); err != nil {
		t.Fatalf("initial SyncOnce failed: %v", err)
	}

	snap := syncer.CurrentSnapshot()
	if snap == nil || snap.Version != "v1" {
		t.Fatalf("expected snapshot v1, got %+v", snap)
	}
	if _, err := rtr.Match(http.MethodGet, "/api/users/42"); err != nil {
		t.Fatalf("expected route /api/users/* to match after v1 sync: %v", err)
	}

	// Simulate Control Plane outage: last valid snapshot must be preserved.
	failNext.Store(true)
	if err := syncer.SyncOnce(context.Background()); err == nil {
		t.Fatal("expected error when control plane returns 500")
	}
	if got := syncer.CurrentSnapshot(); got == nil || got.Version != "v1" {
		t.Fatalf("expected v1 snapshot preserved after failure, got %+v", got)
	}
	if _, err := rtr.Match(http.MethodGet, "/api/users/42"); err != nil {
		t.Fatalf("expected route to remain active after failed sync: %v", err)
	}

	// Recover with v2 snapshot.
	failNext.Store(false)
	version.Store("v2")
	if err := syncer.SyncOnce(context.Background()); err != nil {
		t.Fatalf("recovery SyncOnce failed: %v", err)
	}
	if got := syncer.CurrentSnapshot(); got == nil || got.Version != "v2" {
		t.Fatalf("expected v2 snapshot after recovery, got %+v", got)
	}
	if _, err := rtr.Match(http.MethodGet, "/api/v2/users/42"); err != nil {
		t.Fatalf("expected route /api/v2/users/* to match after v2 sync: %v", err)
	}
}

func TestSyncerRejectsInvalidJSONAndConcurrentReads(t *testing.T) {
	server := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.WriteHeader(http.StatusOK)
		_, _ = w.Write([]byte(`{"version":""}`))
	}))
	defer server.Close()

	logger := observability.NewLogger("error", io.Discard)
	rtr := router.New()
	syncer := NewSyncer(server.URL, "secret-token", 5*time.Second, rtr, logger)

	if err := syncer.SyncOnce(context.Background()); err == nil {
		t.Fatal("expected validation error for empty version")
	}

	// Concurrent snapshot access under race detector.
	var wg sync.WaitGroup
	for i := 0; i < 10; i++ {
		wg.Add(1)
		go func() {
			defer wg.Done()
			for j := 0; j < 50; j++ {
				_ = syncer.CurrentSnapshot()
				_, _ = rtr.Match(http.MethodGet, "/api/users/1")
			}
		}()
	}
	wg.Wait()
}

func TestBuildSnapshotKeepsMultipleRoutesAndPrioritizedHealthyTargets(t *testing.T) {
	remote := sampleRemoteConfig("priorities", "http://unused:8080")
	inactive := false
	remote.Upstreams[0].Targets = []RemoteTarget{
		{ID: 11, URL: "http://unhealthy:8080", Weight: 1, IsHealthy: false, Priority: 1, HealthState: "UNHEALTHY"},
		{ID: 12, URL: "http://primary:8080", Weight: 1, IsHealthy: true, Priority: 10, HealthState: "HEALTHY"},
		{ID: 13, URL: "http://recovering:8080", Weight: 1, IsHealthy: true, Priority: 20, HealthState: "RECOVERING"},
		{ID: 14, URL: "http://disabled:8080", Weight: 1, IsHealthy: true, IsActive: &inactive, Priority: 0, HealthState: "HEALTHY"},
	}

	remote.Routes = append(remote.Routes, RemoteRoute{
		ID:         101,
		Name:       "orders-by-id",
		Path:       "/api/orders/{id}",
		Methods:    []string{"GET"},
		UpstreamID: 1,
		IsActive:   true,
	})

	snapshot, err := BuildSnapshot(remote)
	if err != nil {
		t.Fatalf("build snapshot: %v", err)
	}
	if len(snapshot.Routes) != 2 {
		t.Fatalf("expected both routes in snapshot, got %d", len(snapshot.Routes))
	}
	route := snapshot.Routes[0]
	if len(route.UpstreamURLs) != 3 || route.UpstreamURLs[0] != "http://unhealthy:8080" {
		t.Fatalf("expected active targets sorted by priority, got %v", route.UpstreamURLs)
	}

	rtr := router.New()
	if err := rtr.UpdateRoutes(snapshot.Routes); err != nil {
		t.Fatalf("update router: %v", err)
	}
	match, err := rtr.Match(http.MethodGet, "/api/orders/42")
	if err != nil {
		t.Fatalf("match parameterized order route: %v", err)
	}
	if match.Route.UpstreamURL != "http://primary:8080" {
		t.Fatalf("expected healthy preferred target, got %q", match.Route.UpstreamURL)
	}
}

func TestBuildSnapshotPropagatesTargetRateLimitPolicy(t *testing.T) {
	remote := sampleRemoteConfig("target-rate-limit", "http://target-a:8080")
	remote.Upstreams[0].Targets[0].RateLimitEnabled = true
	remote.Upstreams[0].Targets[0].RateLimitMaxRequests = 30
	remote.Upstreams[0].Targets[0].RateLimitWindowSeconds = 60

	snapshot, err := BuildSnapshot(remote)
	if err != nil {
		t.Fatalf("build snapshot: %v", err)
	}
	if len(snapshot.Routes) != 1 {
		t.Fatalf("expected one route, got %d", len(snapshot.Routes))
	}
	route := snapshot.Routes[0]
	if len(route.TargetRateLimitEnabled) != 1 ||
		!route.TargetRateLimitEnabled[0] ||
		route.TargetRateLimitMaxRequests[0] != 30 ||
		route.TargetRateLimitWindowSeconds[0] != 60 {
		t.Fatalf("target rate limit policy not propagated: %+v", route)
	}
}

func TestBuildSnapshotCompilesClientPolicies(t *testing.T) {
	upstreams := []int64{1}
	routes := []int64{100}
	methods := []string{"get", "POST"}
	paths := []string{"/api/users/{id}", "/api/orders/*"}
	remote := sampleRemoteConfig("client-policies", "http://service:8080")
	remote.ClientPolicies = []RemoteClientPolicy{
		{
			APIClientID:        3,
			IsActive:           true,
			AllowedUpstreamIDs: &upstreams,
			AllowedRouteIDs:    &routes,
			AllowedMethods:     &methods,
			AllowedPaths:       &paths,
		},
		{APIClientID: 4, IsActive: false},
	}

	snapshot, err := BuildSnapshot(remote)
	if err != nil {
		t.Fatalf("build snapshot: %v", err)
	}
	policy, ok := snapshot.ClientPolicies[3]
	if !ok || !policy.IsActive {
		t.Fatalf("expected active compiled policy for client 3, got %+v", policy)
	}
	if _, ok := policy.AllowedUpstreamIDs[1]; !ok {
		t.Fatal("expected upstream 1 to be allowed")
	}
	if _, ok := policy.AllowedRouteIDs[100]; !ok {
		t.Fatal("expected route 100 to be allowed")
	}
	if _, ok := policy.AllowedMethods["GET"]; !ok {
		t.Fatal("expected GET method to be normalized to uppercase")
	}
	if len(policy.AllowedPathMatchers) != 2 || !policy.AllowedPathMatchers[0].Match("/api/users/42") {
		t.Fatalf("unexpected compiled path matchers: %+v", policy.AllowedPathMatchers)
	}
	if _, ok := snapshot.ClientPolicies[4]; ok {
		t.Fatal("inactive policy must not be loaded")
	}
}

func TestBuildSnapshotRejectsInvalidClientPoliciesAndPreservesLastValidSnapshot(t *testing.T) {
	config := sampleRemoteConfig("valid-client-policy", "http://service:8080")
	var fail atomic.Bool
	var current atomic.Value
	current.Store(config)

	server := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if fail.Load() {
			w.WriteHeader(http.StatusInternalServerError)
			return
		}
		w.Header().Set("Content-Type", "application/json")
		_ = json.NewEncoder(w).Encode(current.Load().(RemoteConfig))
	}))
	defer server.Close()

	logger := observability.NewLogger("error", io.Discard)
	rtr := router.New()
	syncer := NewSyncer(server.URL, "secret", time.Second, rtr, logger)
	if err := syncer.SyncOnce(context.Background()); err != nil {
		t.Fatalf("initial sync: %v", err)
	}

	invalidMethods := []string{"GET", "UNKNOWN"}
	invalidConfig := current.Load().(RemoteConfig)
	invalidConfig.Version = "invalid-methods"
	invalidConfig.ClientPolicies = []RemoteClientPolicy{{
		APIClientID: 3, IsActive: true, AllowedMethods: &invalidMethods,
	}}
	current.Store(invalidConfig)
	if err := syncer.SyncOnce(context.Background()); err == nil {
		t.Fatal("expected invalid HTTP method to be rejected")
	}
	if got := syncer.CurrentSnapshot(); got == nil || got.Version != "valid-client-policy" {
		t.Fatalf("invalid client policy must preserve last valid snapshot, got %+v", got)
	}

	invalidPaths := []string{"/api/*/items"}
	invalidConfig = current.Load().(RemoteConfig)
	invalidConfig.Version = "invalid-paths"
	invalidConfig.ClientPolicies = []RemoteClientPolicy{{
		APIClientID: 3, IsActive: true, AllowedPaths: &invalidPaths,
	}}
	current.Store(invalidConfig)
	if err := syncer.SyncOnce(context.Background()); err == nil {
		t.Fatal("expected invalid path pattern to be rejected")
	}

	duplicate := current.Load().(RemoteConfig)
	duplicate.Version = "duplicate-policies"
	duplicate.ClientPolicies = []RemoteClientPolicy{
		{APIClientID: 3, IsActive: true},
		{APIClientID: 3, IsActive: true},
	}
	current.Store(duplicate)
	if err := syncer.SyncOnce(context.Background()); err == nil {
		t.Fatal("expected duplicate client policies to be rejected")
	}

	fail.Store(true)
	if err := syncer.SyncOnce(context.Background()); err == nil {
		t.Fatal("expected control plane failure")
	}
	if got := syncer.CurrentSnapshot(); got == nil || got.Version != "valid-client-policy" {
		t.Fatalf("sync failure must preserve last valid snapshot, got %+v", got)
	}
}

func TestBuildSnapshotAppliesUpstreamAuthenticationPolicyAsMinimum(t *testing.T) {
	remote := sampleRemoteConfig("auth-policies", "http://service:8080")
	remote.Routes = []RemoteRoute{
		{ID: 1, Name: "inherited", Path: "/inherited", Methods: []string{"GET"}, UpstreamID: 1, IsActive: true},
		{ID: 2, Name: "route-only", Path: "/route-only", Methods: []string{"GET"}, UpstreamID: 1, IsActive: true, RequireAPIKey: true},
		{ID: 3, Name: "both", Path: "/both", Methods: []string{"GET"}, UpstreamID: 1, IsActive: true, RequireAPIKey: true},
	}

	snapshot, err := BuildSnapshot(remote)
	if err != nil {
		t.Fatalf("build public upstream snapshot: %v", err)
	}
	for _, route := range snapshot.Routes {
		if route.RequireAPIKey != (route.Name == "route-only" || route.Name == "both") {
			t.Fatalf("route policy not applied correctly for %q: require=%t", route.Name, route.RequireAPIKey)
		}
	}

	remote.Version = "protected-upstream"
	remote.Upstreams[0].RequireAPIKey = true
	snapshot, err = BuildSnapshot(remote)
	if err != nil {
		t.Fatalf("build protected upstream snapshot: %v", err)
	}
	for _, route := range snapshot.Routes {
		if !route.RequireAPIKey {
			t.Fatalf("upstream policy did not protect route %q", route.Name)
		}
	}
}
