package router

import (
	"encoding/json"
	"errors"
	"fmt"
	"os"
	"sort"
	"strings"
	"sync/atomic"

	"github.com/gustavo/gogate/gateway/internal/health"
)

var (
	// ErrRouteNotFound indicates no active route matched the requested path.
	ErrRouteNotFound = errors.New("route not found")
	// ErrMethodNotAllowed indicates a route matched the path, but not the HTTP method.
	ErrMethodNotAllowed = errors.New("method not allowed")
)

// Route defines a gateway routing rule from an incoming path/method to an upstream target.
type Route struct {
	ID                string   `json:"id"`
	Name              string   `json:"name"`
	Path              string   `json:"path"`
	Methods           []string `json:"methods"`
	UpstreamID        string   `json:"upstream_id"`
	UpstreamName      string   `json:"upstream_name,omitempty"`
	UpstreamURL       string   `json:"upstream_url"`
	UpstreamURLs      []string `json:"upstream_urls,omitempty"`
	TargetWeights     []int    `json:"target_weights,omitempty"`
	TargetIDs         []string `json:"target_ids,omitempty"`
	TargetNames       []string `json:"target_names,omitempty"`
	TargetHealthy     []bool   `json:"target_healthy,omitempty"`
	TargetStates      []string `json:"target_states,omitempty"`
	TargetPriorities  []int    `json:"target_priorities,omitempty"`
	RequireAPIKey     bool     `json:"require_api_key,omitempty"`
	RateLimitPolicyID string   `json:"rate_limit_policy_id,omitempty"`
	StripPrefix       bool     `json:"strip_prefix"`
	IsActive          bool     `json:"is_active"`
}

// MatchResult contains the matched route and the rewritten downstream path.
type MatchResult struct {
	Route       Route
	ForwardPath string
}

// MethodNotAllowedError carries allowed methods for HTTP 405 responses.
type MethodNotAllowedError struct {
	AllowedMethods []string
}

func (e *MethodNotAllowedError) Error() string {
	return ErrMethodNotAllowed.Error()
}

func (e *MethodNotAllowedError) Unwrap() error {
	return ErrMethodNotAllowed
}

type compiledRoute struct {
	route      Route
	prefix     string
	isWildcard bool
	segments   []string
	literals   int
	parameters int
	methods    map[string]struct{}
	allowAll   bool
	targets    []target
	next       *atomic.Uint64
}

type target struct {
	url      string
	weight   int
	priority int
	healthy  bool
}

type routeTable struct {
	routes []compiledRoute
}

// Router performs lock-free dynamic route lookups against an atomically swapped snapshot.
type Router struct {
	table atomic.Pointer[routeTable]
}

// New creates an empty Router ready to receive route snapshots.
func New() *Router {
	r := &Router{}
	r.table.Store(&routeTable{})
	return r
}

// UpdateRoutes validates, compiles, and atomically swaps the active route snapshot.
func (r *Router) UpdateRoutes(routes []Route) error {
	compiled := make([]compiledRoute, 0, len(routes))

	for _, rt := range routes {
		if !rt.IsActive {
			continue
		}
		if strings.TrimSpace(rt.Path) == "" {
			return fmt.Errorf("route %q has empty path", rt.Name)
		}
		cr, err := compileRoute(rt)
		if err != nil {
			return fmt.Errorf("route %q invalid: %w", rt.Name, err)
		}
		compiled = append(compiled, cr)
	}

	// Sort exact routes before wildcard routes, then longer prefixes before shorter ones.
	sort.SliceStable(compiled, func(i, j int) bool {
		if compiled[i].literals != compiled[j].literals {
			return compiled[i].literals > compiled[j].literals
		}
		if compiled[i].isWildcard != compiled[j].isWildcard {
			return !compiled[i].isWildcard
		}
		if compiled[i].parameters != compiled[j].parameters {
			return compiled[i].parameters < compiled[j].parameters
		}
		if len(compiled[i].segments) != len(compiled[j].segments) {
			return len(compiled[i].segments) > len(compiled[j].segments)
		}
		if len(compiled[i].prefix) != len(compiled[j].prefix) {
			return len(compiled[i].prefix) > len(compiled[j].prefix)
		}
		return compiled[i].route.Path < compiled[j].route.Path
	})

	r.table.Store(&routeTable{routes: compiled})
	return nil
}

// Match finds the highest-priority active route matching method and requestPath.
func (r *Router) Match(method, requestPath string) (MatchResult, error) {
	snapshot := r.table.Load()
	if snapshot == nil || len(snapshot.routes) == 0 {
		return MatchResult{}, ErrRouteNotFound
	}

	cleanPath := normalizePath(requestPath)
	upperMethod := strings.ToUpper(strings.TrimSpace(method))

	var pathMatched []*compiledRoute
	for i := range snapshot.routes {
		cr := &snapshot.routes[i]
		if !cr.matchesPath(cleanPath) {
			continue
		}
		pathMatched = append(pathMatched, cr)
		if cr.matchesMethod(upperMethod) {
			route := cr.route
			if selectedURL := cr.selectTargetURL(); selectedURL != "" {
				route.UpstreamURL = selectedURL
			}
			return MatchResult{
				Route:       route,
				ForwardPath: cr.rewritePath(cleanPath),
			}, nil
		}
	}

	if len(pathMatched) > 0 {
		allowed := collectAllowedMethods(pathMatched)
		return MatchResult{}, &MethodNotAllowedError{AllowedMethods: allowed}
	}

	return MatchResult{}, ErrRouteNotFound
}

// RouteCount returns the number of active routes in the current snapshot.
func (r *Router) RouteCount() int {
	snapshot := r.table.Load()
	if snapshot == nil {
		return 0
	}
	return len(snapshot.routes)
}

func (r *Router) Routes() []health.TargetRecord {
	snapshot := r.table.Load()
	if snapshot == nil {
		return nil
	}
	records := make([]health.TargetRecord, 0)
	for i := range snapshot.routes {
		route := snapshot.routes[i].route
		for j, url := range route.UpstreamURLs {
			state := health.StateHealthy
			if j < len(route.TargetStates) {
				switch health.UpstreamState(strings.ToUpper(route.TargetStates[j])) {
				case health.StateUnhealthy:
					state = health.StateUnhealthy
				case health.StateRecovering:
					state = health.StateRecovering
				}
			} else if j < len(route.TargetHealthy) && !route.TargetHealthy[j] {
				state = health.StateUnhealthy
			}
			targetID := ""
			if j < len(route.TargetIDs) {
				targetID = route.TargetIDs[j]
			}
			targetName := route.UpstreamID
			if j < len(route.TargetNames) {
				targetName = route.TargetNames[j]
			}
			records = append(records, health.TargetRecord{
				TargetID:     targetID,
				UpstreamID:   route.UpstreamID,
				UpstreamName: targetName,
				RouteName:    route.Name,
				URL:          url,
				State:        state,
			})
		}
	}
	return records
}

// LoadRoutesFromFile reads a JSON array of routes from disk.
func LoadRoutesFromFile(path string) ([]Route, error) {
	data, err := os.ReadFile(path)
	if err != nil {
		return nil, fmt.Errorf("read routes file: %w", err)
	}

	var routes []Route
	if err := json.Unmarshal(data, &routes); err != nil {
		return nil, fmt.Errorf("decode routes json: %w", err)
	}

	return routes, nil
}

func compileRoute(rt Route) (compiledRoute, error) {
	normalized := normalizePath(rt.Path)
	isWildcard := false
	pattern := normalized

	if strings.HasSuffix(normalized, "/*") {
		isWildcard = true
		pattern = strings.TrimSuffix(normalized, "/*")
		if pattern == "" {
			pattern = "/"
		}
	} else if strings.HasSuffix(normalized, "*") {
		return compiledRoute{}, errors.New("wildcard must use /* suffix")
	}

	segments := splitPath(pattern)
	literals := 0
	parameters := 0
	for _, segment := range segments {
		if strings.ContainsAny(segment, "{}") {
			if len(segment) < 3 || !strings.HasPrefix(segment, "{") || !strings.HasSuffix(segment, "}") {
				return compiledRoute{}, errors.New("path parameters must occupy a full segment, for example {id}")
			}
			parameters++
			continue
		}
		literals++
	}

	methodSet := make(map[string]struct{}, len(rt.Methods))
	allowAll := len(rt.Methods) == 0
	for _, m := range rt.Methods {
		trimmed := strings.ToUpper(strings.TrimSpace(m))
		if trimmed == "*" {
			allowAll = true
			continue
		}
		if trimmed != "" {
			methodSet[trimmed] = struct{}{}
		}
	}

	targets := make([]target, 0, len(rt.UpstreamURLs))
	for i, rawURL := range rt.UpstreamURLs {
		if strings.TrimSpace(rawURL) == "" {
			continue
		}
		weight := 1
		if i < len(rt.TargetWeights) && rt.TargetWeights[i] > 0 {
			weight = rt.TargetWeights[i]
		}
		priority := 100
		if i < len(rt.TargetPriorities) && rt.TargetPriorities[i] > 0 {
			priority = rt.TargetPriorities[i]
		}
		healthy := i >= len(rt.TargetHealthy) || rt.TargetHealthy[i]
		targets = append(targets, target{url: rawURL, weight: weight, priority: priority, healthy: healthy})
	}
	if len(targets) == 0 && strings.TrimSpace(rt.UpstreamURL) != "" {
		targets = append(targets, target{url: rt.UpstreamURL, weight: 1, priority: 100, healthy: true})
	}
	sort.SliceStable(targets, func(i, j int) bool {
		return targets[i].priority < targets[j].priority
	})

	return compiledRoute{
		route:      rt,
		prefix:     pattern,
		isWildcard: isWildcard,
		segments:   segments,
		literals:   literals,
		parameters: parameters,
		methods:    methodSet,
		allowAll:   allowAll,
		targets:    targets,
		next:       &atomic.Uint64{},
	}, nil
}

func (cr *compiledRoute) selectTargetURL() string {
	if len(cr.targets) == 0 {
		return ""
	}

	priority := 0
	for _, target := range cr.targets {
		if target.healthy && (priority == 0 || target.priority < priority) {
			priority = target.priority
		}
	}
	if priority == 0 {
		return ""
	}

	totalWeight := 0
	for _, target := range cr.targets {
		if target.healthy && target.priority == priority {
			totalWeight += target.weight
		}
	}
	if totalWeight <= 0 {
		return cr.targets[0].url
	}

	position := 0
	if cr.next != nil {
		position = int(cr.next.Add(1)-1) % totalWeight
	}
	for _, target := range cr.targets {
		if !target.healthy || target.priority != priority {
			continue
		}
		if position < target.weight {
			return target.url
		}
		position -= target.weight
	}
	return cr.targets[0].url
}

func (cr compiledRoute) matchesPath(requestPath string) bool {
	requestSegments := splitPath(requestPath)
	if cr.isWildcard {
		if len(requestSegments) < len(cr.segments) {
			return false
		}
	} else if len(requestSegments) != len(cr.segments) {
		return false
	}
	if cr.prefix == "/" && len(cr.segments) == 0 {
		return cr.isWildcard || len(requestSegments) == 0
	}
	for i, patternSegment := range cr.segments {
		if isParameterSegment(patternSegment) {
			if requestSegments[i] == "" {
				return false
			}
			continue
		}
		if patternSegment != requestSegments[i] {
			return false
		}
	}
	return true
}

func (cr compiledRoute) matchesMethod(method string) bool {
	if cr.allowAll {
		return true
	}
	_, ok := cr.methods[method]
	return ok
}

func (cr compiledRoute) rewritePath(requestPath string) string {
	if !cr.route.StripPrefix {
		return requestPath
	}
	if cr.prefix == "/" {
		return requestPath
	}
	if !cr.isWildcard {
		return "/"
	}
	requestSegments := splitPath(requestPath)
	if len(requestSegments) <= len(cr.segments) {
		return "/"
	}
	return "/" + strings.Join(requestSegments[len(cr.segments):], "/")
}

func normalizePath(p string) string {
	trimmed := strings.TrimSpace(p)
	if trimmed == "" {
		return "/"
	}
	if !strings.HasPrefix(trimmed, "/") {
		trimmed = "/" + trimmed
	}
	if len(trimmed) > 1 {
		trimmed = strings.TrimRight(trimmed, "/")
	}
	return trimmed
}

func splitPath(path string) []string {
	clean := strings.Trim(path, "/")
	if clean == "" {
		return nil
	}
	return strings.Split(clean, "/")
}

func isParameterSegment(segment string) bool {
	return len(segment) >= 3 && strings.HasPrefix(segment, "{") && strings.HasSuffix(segment, "}")
}

func collectAllowedMethods(routes []*compiledRoute) []string {
	seen := make(map[string]struct{})
	for _, cr := range routes {
		for m := range cr.methods {
			seen[m] = struct{}{}
		}
	}
	allowed := make([]string, 0, len(seen))
	for m := range seen {
		allowed = append(allowed, m)
	}
	sort.Strings(allowed)
	return allowed
}
