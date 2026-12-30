package router

import (
	"errors"
	"net/http"
	"os"
	"path/filepath"
	"sync"
	"testing"
)

func TestRouterRoundRobinExcludesUnhealthyTargets(t *testing.T) {
	r := New()
	err := r.UpdateRoutes([]Route{{
		Name: "rr", Path: "/rr/*", Methods: []string{"GET"}, Algorithm: "round_robin",
		UpstreamURLs:  []string{"http://one", "http://two", "http://three"},
		TargetWeights: []int{5, 3, 2},
		TargetHealthy: []bool{true, false, true},
		IsActive:      true,
	}})
	if err != nil {
		t.Fatal(err)
	}
	got := []string{}
	for i := 0; i < 4; i++ {
		match, err := r.Match(http.MethodGet, "/rr/test")
		if err != nil {
			t.Fatal(err)
		}
		got = append(got, match.Route.UpstreamURL)
	}
	if got[0] != "http://one" || got[1] != "http://three" || got[2] != "http://one" || got[3] != "http://three" {
		t.Fatalf("unexpected round robin sequence: %v", got)
	}
}

func TestRouterWeightedRoundRobinRespectsWeights(t *testing.T) {
	r := New()
	err := r.UpdateRoutes([]Route{{
		Name: "weighted-rr", Path: "/weighted-rr/*", Methods: []string{"GET"},
		Algorithm:     "weighted_round_robin",
		UpstreamURLs:  []string{"http://one", "http://two"},
		TargetWeights: []int{3, 1},
		TargetHealthy: []bool{true, true},
		IsActive:      true,
	}})
	if err != nil {
		t.Fatal(err)
	}

	counts := map[string]int{}
	for i := 0; i < 400; i++ {
		match, err := r.Match(http.MethodGet, "/weighted-rr/test")
		if err != nil {
			t.Fatal(err)
		}
		counts[match.Route.UpstreamURL]++
	}
	if counts["http://one"] != 300 || counts["http://two"] != 100 {
		t.Fatalf("unexpected weighted round robin distribution: %v", counts)
	}
}

func TestRouterLeastConnections(t *testing.T) {
	r := New()
	err := r.UpdateRoutes([]Route{{
		Name: "least", Path: "/least/*", Methods: []string{"GET"}, Algorithm: "least_connections",
		UpstreamURLs:  []string{"http://one", "http://two"},
		TargetHealthy: []bool{true, true},
		IsActive:      true,
	}})
	if err != nil {
		t.Fatal(err)
	}

	first, err := r.Match(http.MethodGet, "/least/test")
	if err != nil {
		t.Fatal(err)
	}
	if first.Route.UpstreamURL != "http://one" {
		t.Fatalf("expected one, got %s", first.Route.UpstreamURL)
	}

	second, err := r.Match(http.MethodGet, "/least/test")
	if err != nil {
		t.Fatal(err)
	}
	if second.Route.UpstreamURL != "http://two" {
		t.Fatalf("expected two, got %s", second.Route.UpstreamURL)
	}

	first.Release()
	third, err := r.Match(http.MethodGet, "/least/test")
	if err != nil {
		t.Fatal(err)
	}
	if third.Route.UpstreamURL != "http://one" {
		t.Fatalf("expected one after release, got %s", third.Route.UpstreamURL)
	}
	second.Release()
	third.Release()
}

func TestRouterIPAndConsistentHashAffinity(t *testing.T) {
	r := New()
	err := r.UpdateRoutes([]Route{
		{Name: "ip", Path: "/ip/*", Methods: []string{"GET"}, Algorithm: "ip_hash", UpstreamURLs: []string{"http://one", "http://two"}, TargetHealthy: []bool{true, true}, IsActive: true},
		{Name: "consistent", Path: "/consistent/*", Methods: []string{"GET"}, Algorithm: "consistent_hash", UpstreamURLs: []string{"http://one", "http://two"}, TargetHealthy: []bool{true, true}, IsActive: true},
	})
	if err != nil {
		t.Fatal(err)
	}

	ipMatch1, err := r.MatchWithIP(http.MethodGet, "/ip/test", "192.0.2.10")
	if err != nil {
		t.Fatal(err)
	}
	ipMatch2, err := r.MatchWithIP(http.MethodGet, "/ip/test", "192.0.2.10")
	if err != nil {
		t.Fatal(err)
	}
	if ipMatch1.Route.UpstreamURL != ipMatch2.Route.UpstreamURL {
		t.Fatalf("IP affinity changed: %s != %s", ipMatch1.Route.UpstreamURL, ipMatch2.Route.UpstreamURL)
	}

	consistent1, err := r.MatchWithIP(http.MethodGet, "/consistent/test", "192.0.2.10")
	if err != nil {
		t.Fatal(err)
	}
	consistent2, err := r.MatchWithIP(http.MethodGet, "/consistent/test", "192.0.2.10")
	if err != nil {
		t.Fatal(err)
	}
	if consistent1.Route.UpstreamURL != consistent2.Route.UpstreamURL {
		t.Fatalf("consistent hash changed: %s != %s", consistent1.Route.UpstreamURL, consistent2.Route.UpstreamURL)
	}
}

func TestRouterRandomAndWeightedRandomOnlySelectHealthyTargets(t *testing.T) {
	randomRouter := New()
	if err := randomRouter.UpdateRoutes([]Route{{
		Name: "random", Path: "/random/*", Methods: []string{"GET"}, Algorithm: "random",
		UpstreamURLs:  []string{"http://healthy", "http://unhealthy"},
		TargetHealthy: []bool{true, false},
		IsActive:      true,
	}}); err != nil {
		t.Fatal(err)
	}
	for i := 0; i < 50; i++ {
		match, err := randomRouter.Match(http.MethodGet, "/random/test")
		if err != nil {
			t.Fatal(err)
		}
		if match.Route.UpstreamURL != "http://healthy" {
			t.Fatalf("random selected unhealthy target: %s", match.Route.UpstreamURL)
		}
	}

	weightedRouter := New()
	if err := weightedRouter.UpdateRoutes([]Route{{
		Name: "weighted-random", Path: "/weighted-random/*", Methods: []string{"GET"}, Algorithm: "weighted_random",
		UpstreamURLs:  []string{"http://one", "http://two"},
		TargetWeights: []int{5, 1},
		TargetHealthy: []bool{true, true},
		IsActive:      true,
	}}); err != nil {
		t.Fatal(err)
	}
	oneCount := 0
	for i := 0; i < 2000; i++ {
		match, err := weightedRouter.Match(http.MethodGet, "/weighted-random/test")
		if err != nil {
			t.Fatal(err)
		}
		if match.Route.UpstreamURL != "http://one" && match.Route.UpstreamURL != "http://two" {
			t.Fatalf("weighted random selected invalid target: %s", match.Route.UpstreamURL)
		}
		if match.Route.UpstreamURL == "http://one" {
			oneCount++
		}
	}
	if oneCount < 1550 || oneCount > 1750 {
		t.Fatalf("weighted random 5:1 proportion out of range: one=%d", oneCount)
	}
}

func TestRouterIPHashInvalidIPFallsBackSafely(t *testing.T) {
	r := New()
	if err := r.UpdateRoutes([]Route{{
		Name: "ip", Path: "/ip-invalid/*", Methods: []string{"GET"}, Algorithm: "ip_hash",
		UpstreamURLs:  []string{"http://one", "http://two"},
		TargetHealthy: []bool{true, true},
		IsActive:      true,
	}}); err != nil {
		t.Fatal(err)
	}
	match, err := r.MatchWithIP(http.MethodGet, "/ip-invalid/test", "not-an-ip")
	if err != nil {
		t.Fatal(err)
	}
	if match.Route.UpstreamURL == "" {
		t.Fatal("invalid IP should fall back to an eligible target")
	}
}

func TestRouterWeightedTargetSelection(t *testing.T) {
	r := New()
	err := r.UpdateRoutes([]Route{{
		ID:            "1",
		Name:          "weighted",
		Path:          "/weighted/*",
		Methods:       []string{"GET"},
		UpstreamID:    "weighted-upstream",
		UpstreamURL:   "http://one",
		UpstreamURLs:  []string{"http://one", "http://two"},
		TargetWeights: []int{2, 1},
		IsActive:      true,
	}})
	if err != nil {
		t.Fatalf("update routes: %v", err)
	}

	got := make([]string, 0, 6)
	for i := 0; i < 6; i++ {
		match, err := r.Match(http.MethodGet, "/weighted/test")
		if err != nil {
			t.Fatalf("match route: %v", err)
		}
		got = append(got, match.Route.UpstreamURL)
	}

	expected := []string{"http://one", "http://one", "http://two", "http://one", "http://one", "http://two"}
	for i := range expected {
		if got[i] != expected[i] {
			t.Fatalf("selection %d: expected %q, got %q", i, expected[i], got[i])
		}
	}
}

func TestRouterConcurrentWeightedRoundRobinDistribution(t *testing.T) {
	r := New()
	if err := r.UpdateRoutes([]Route{{
		Name: "concurrent-weighted", Path: "/concurrent/*", Methods: []string{"GET"},
		Algorithm:     "weighted_round_robin",
		UpstreamURLs:  []string{"http://one", "http://two"},
		TargetWeights: []int{3, 1},
		TargetHealthy: []bool{true, true},
		IsActive:      true,
	}}); err != nil {
		t.Fatal(err)
	}

	counts := map[string]int{}
	var mu sync.Mutex
	var wg sync.WaitGroup
	for i := 0; i < 400; i++ {
		wg.Add(1)
		go func() {
			defer wg.Done()
			match, err := r.Match(http.MethodGet, "/concurrent/test")
			if err != nil {
				t.Errorf("match failed: %v", err)
				return
			}
			mu.Lock()
			counts[match.Route.UpstreamURL]++
			mu.Unlock()
		}()
	}
	wg.Wait()
	if counts["http://one"] != 300 || counts["http://two"] != 100 {
		t.Fatalf("unexpected concurrent weighted distribution: %v", counts)
	}
}

func TestRouterMatchPrecedenceAndStripPrefix(t *testing.T) {
	r := New()
	err := r.UpdateRoutes([]Route{
		{
			ID:          "1",
			Name:        "users-wildcard",
			Path:        "/api/users/*",
			Methods:     []string{"GET", "POST"},
			UpstreamID:  "users",
			UpstreamURL: "http://users-service:8081",
			StripPrefix: true,
			IsActive:    true,
		},
		{
			ID:          "2",
			Name:        "users-exact",
			Path:        "/api/users/me",
			Methods:     []string{"GET"},
			UpstreamID:  "profile",
			UpstreamURL: "http://profile-service:8082",
			StripPrefix: false,
			IsActive:    true,
		},
		{
			ID:          "3",
			Name:        "inactive-orders",
			Path:        "/api/orders/*",
			Methods:     []string{"GET"},
			UpstreamID:  "orders",
			UpstreamURL: "http://orders-service:8083",
			StripPrefix: false,
			IsActive:    false,
		},
	})
	if err != nil {
		t.Fatalf("unexpected UpdateRoutes error: %v", err)
	}

	if r.RouteCount() != 2 {
		t.Fatalf("expected 2 active routes, got %d", r.RouteCount())
	}

	// Exact route takes precedence over wildcard route.
	match, err := r.Match(http.MethodGet, "/api/users/me")
	if err != nil {
		t.Fatalf("expected match for /api/users/me, got: %v", err)
	}
	if match.Route.ID != "2" || match.ForwardPath != "/api/users/me" {
		t.Fatalf("unexpected exact match result: %+v", match)
	}

	// Wildcard route with StripPrefix=true.
	match, err = r.Match(http.MethodPost, "/api/users/42/sessions")
	if err != nil {
		t.Fatalf("expected match for /api/users/42/sessions, got: %v", err)
	}
	if match.Route.ID != "1" || match.ForwardPath != "/42/sessions" {
		t.Fatalf("expected stripped path /42/sessions, got %+v", match)
	}

	// Wildcard root prefix match with StripPrefix=true resolves to "/".
	match, err = r.Match(http.MethodGet, "/api/users")
	if err != nil {
		t.Fatalf("expected match for /api/users, got: %v", err)
	}
	if match.ForwardPath != "/" {
		t.Fatalf("expected stripped path /, got %q", match.ForwardPath)
	}

	// Inactive route returns ErrRouteNotFound.
	if _, err := r.Match(http.MethodGet, "/api/orders/1"); !errors.Is(err, ErrRouteNotFound) {
		t.Fatalf("expected ErrRouteNotFound for inactive route, got %v", err)
	}

	// Method mismatch returns ErrMethodNotAllowed with allowed methods.
	_, err = r.Match(http.MethodDelete, "/api/users/42")
	if !errors.Is(err, ErrMethodNotAllowed) {
		t.Fatalf("expected ErrMethodNotAllowed, got %v", err)
	}
	var methodErr *MethodNotAllowedError
	if !errors.As(err, &methodErr) {
		t.Fatal("expected MethodNotAllowedError")
	}
	if len(methodErr.AllowedMethods) != 2 || methodErr.AllowedMethods[0] != "GET" || methodErr.AllowedMethods[1] != "POST" {
		t.Fatalf("unexpected allowed methods: %v", methodErr.AllowedMethods)
	}
}

func TestRouterPrefixBoundaryDoesNotMatchPartialSegment(t *testing.T) {
	r := New()
	if err := r.UpdateRoutes([]Route{
		{
			ID:          "1",
			Name:        "users",
			Path:        "/api/users/*",
			Methods:     []string{"GET"},
			UpstreamURL: "http://users:8081",
			IsActive:    true,
		},
	}); err != nil {
		t.Fatalf("unexpected error: %v", err)
	}

	if _, err := r.Match(http.MethodGet, "/api/users-v2/123"); !errors.Is(err, ErrRouteNotFound) {
		t.Fatalf("expected /api/users-v2/123 not to match /api/users/*, got %v", err)
	}
}

func TestRouterMatchesDynamicSegmentsAndPrefersMoreSpecificRoutes(t *testing.T) {
	r := New()
	if err := r.UpdateRoutes([]Route{
		{ID: "generic", Name: "generic", Path: "/api/{type}/{id}", Methods: []string{"GET"}, UpstreamURL: "http://generic", IsActive: true},
		{ID: "orders", Name: "orders", Path: "/api/orders/{id}", Methods: []string{"GET"}, UpstreamURL: "http://orders", IsActive: true},
	}); err != nil {
		t.Fatalf("update routes: %v", err)
	}

	match, err := r.Match(http.MethodGet, "/api/orders/42")
	if err != nil {
		t.Fatalf("match specific parameterized route: %v", err)
	}
	if match.Route.ID != "orders" {
		t.Fatalf("expected more specific route, got %q", match.Route.ID)
	}

	match, err = r.Match(http.MethodGet, "/api/users/42")
	if err != nil {
		t.Fatalf("match generic parameterized route: %v", err)
	}
	if match.Route.ID != "generic" {
		t.Fatalf("expected generic route, got %q", match.Route.ID)
	}

	if _, err := r.Match(http.MethodGet, "/api/users/"); !errors.Is(err, ErrRouteNotFound) {
		t.Fatalf("expected empty parameter not to match, got %v", err)
	}
}

func TestRouterStripsDynamicWildcardPrefixAndHonorsTargetPriority(t *testing.T) {
	r := New()
	if err := r.UpdateRoutes([]Route{{
		ID:               "priority-route",
		Name:             "priority-route",
		Path:             "/api/orders/{id}/*",
		Methods:          []string{"GET"},
		UpstreamURLs:     []string{"http://backup", "http://primary", "http://same-priority"},
		TargetWeights:    []int{1, 1, 1},
		TargetPriorities: []int{20, 10, 10},
		TargetHealthy:    []bool{true, true, true},
		StripPrefix:      true,
		IsActive:         true,
	}}); err != nil {
		t.Fatalf("update routes: %v", err)
	}

	for i := 0; i < 6; i++ {
		match, err := r.Match(http.MethodGet, "/api/orders/42/history")
		if err != nil {
			t.Fatalf("match parameterized wildcard route: %v", err)
		}
		if match.ForwardPath != "/history" {
			t.Fatalf("expected stripped suffix /history, got %q", match.ForwardPath)
		}
		if match.Route.UpstreamURL == "http://backup" {
			t.Fatalf("lower-priority target selected before preferred targets: %s", match.Route.UpstreamURL)
		}
	}
}

func TestRouterRejectsMalformedParameterSegment(t *testing.T) {
	r := New()
	err := r.UpdateRoutes([]Route{{
		Name:     "malformed",
		Path:     "/api/{id",
		IsActive: true,
	}})
	if err == nil {
		t.Fatal("expected malformed route parameter to be rejected")
	}
}

func TestRouterConcurrentReadsAndUpdates(t *testing.T) {
	r := New()
	initial := []Route{
		{ID: "1", Name: "v1", Path: "/api/v1/*", Methods: []string{"GET"}, UpstreamURL: "http://svc:8080", IsActive: true},
	}
	if err := r.UpdateRoutes(initial); err != nil {
		t.Fatalf("unexpected error: %v", err)
	}

	var wg sync.WaitGroup
	for i := 0; i < 16; i++ {
		wg.Add(1)
		go func(idx int) {
			defer wg.Done()
			for j := 0; j < 200; j++ {
				if idx%4 == 0 {
					_ = r.UpdateRoutes(initial)
				} else {
					_, _ = r.Match(http.MethodGet, "/api/v1/items")
				}
			}
		}(i)
	}
	wg.Wait()
}

func TestLoadRoutesFromFile(t *testing.T) {
	dir := t.TempDir()
	filePath := filepath.Join(dir, "routes.json")
	content := `[{"id":"r1","name":"users","path":"/api/users/*","methods":["GET"],"upstream_id":"u1","upstream_url":"http://127.0.0.1:9001","strip_prefix":true,"is_active":true}]`
	if err := os.WriteFile(filePath, []byte(content), 0o600); err != nil {
		t.Fatalf("write temp routes file: %v", err)
	}

	routes, err := LoadRoutesFromFile(filePath)
	if err != nil {
		t.Fatalf("unexpected LoadRoutesFromFile error: %v", err)
	}
	if len(routes) != 1 || routes[0].Name != "users" {
		t.Fatalf("unexpected routes loaded: %+v", routes)
	}
}
