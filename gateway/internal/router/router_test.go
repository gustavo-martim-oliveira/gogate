package router

import (
	"errors"
	"net/http"
	"os"
	"path/filepath"
	"sync"
	"testing"
)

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
