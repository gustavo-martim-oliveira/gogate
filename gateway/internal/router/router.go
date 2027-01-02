package router

import (
	"crypto/rand"
	"crypto/sha256"
	"encoding/json"
	"errors"
	"fmt"
	"math/big"
	"net"
	"os"
	"sort"
	"strings"
	"sync"
	"sync/atomic"

	"github.com/gustavo-martim-oliveira/gogate/gateway/internal/health"
)

var (
	// ErrRouteNotFound indicates no active route matched the requested path.
	ErrRouteNotFound = errors.New("route not found")
	// ErrMethodNotAllowed indicates a route matched the path, but not the HTTP method.
	ErrMethodNotAllowed = errors.New("method not allowed")
)

// Route defines a gateway routing rule from an incoming path/method to an upstream target.
type Route struct {
	ID                           string   `json:"id"`
	Name                         string   `json:"name"`
	Path                         string   `json:"path"`
	Methods                      []string `json:"methods"`
	UpstreamID                   string   `json:"upstream_id"`
	UpstreamName                 string   `json:"upstream_name,omitempty"`
	UpstreamURL                  string   `json:"upstream_url"`
	UpstreamURLs                 []string `json:"upstream_urls,omitempty"`
	TargetWeights                []int    `json:"target_weights,omitempty"`
	TargetIDs                    []string `json:"target_ids,omitempty"`
	TargetNames                  []string `json:"target_names,omitempty"`
	TargetHealthy                []bool   `json:"target_healthy,omitempty"`
	TargetStates                 []string `json:"target_states,omitempty"`
	TargetPriorities             []int    `json:"target_priorities,omitempty"`
	TargetRateLimitEnabled       []bool   `json:"target_rate_limit_enabled,omitempty"`
	TargetRateLimitMaxRequests   []int    `json:"target_rate_limit_max_requests,omitempty"`
	TargetRateLimitWindowSeconds []int    `json:"target_rate_limit_window_seconds,omitempty"`
	Algorithm                    string   `json:"algorithm,omitempty"`
	FailbackStrategy             string   `json:"failback_strategy,omitempty"`
	ManualReintegratedAt         []string `json:"manual_reintegrated_at,omitempty"`
	RequireAPIKey                bool     `json:"require_api_key,omitempty"`
	RateLimitPolicyID            string   `json:"rate_limit_policy_id,omitempty"`
	StripPrefix                  bool     `json:"strip_prefix"`
	IsActive                     bool     `json:"is_active"`
}

// MatchResult contains the matched route and the rewritten downstream path.
type MatchResult struct {
	Route       Route
	ForwardPath string
	release     func()
}

// Release releases an acquired in-flight connection slot, if the route uses Least Connections.
func (m MatchResult) Release() {
	if m.release != nil {
		m.release()
	}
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

// PathMatcher compiles a route-compatible path pattern (exact, {parameters}, /* suffix).
// It is shared by route resolution and API client path authorization policies.
type PathMatcher struct {
	prefix     string
	isWildcard bool
	segments   []string
}

// CompilePathPattern validates and compiles a path pattern using the router syntax.
func CompilePathPattern(pattern string) (PathMatcher, error) {
	trimmed := strings.TrimSpace(pattern)
	if trimmed == "" || !strings.HasPrefix(trimmed, "/") {
		return PathMatcher{}, errors.New("path pattern must start with /")
	}
	normalized := normalizePath(trimmed)
	isWildcard := false
	prefix := normalized

	if strings.HasSuffix(normalized, "/*") {
		isWildcard = true
		prefix = strings.TrimSuffix(normalized, "/*")
		if prefix == "" {
			prefix = "/"
		}
		if strings.Contains(prefix, "*") {
			return PathMatcher{}, errors.New("wildcard must only appear as a trailing /* suffix")
		}
	} else if strings.Contains(normalized, "*") {
		return PathMatcher{}, errors.New("wildcard must use /* suffix")
	}

	segments := splitPath(prefix)
	for _, segment := range segments {
		if strings.ContainsAny(segment, "{}") {
			if !isParameterSegment(segment) || strings.ContainsAny(segment[1:len(segment)-1], "{}") {
				return PathMatcher{}, errors.New("path parameters must occupy a full segment, for example {id}")
			}
		}
	}

	return PathMatcher{
		prefix:     prefix,
		isWildcard: isWildcard,
		segments:   segments,
	}, nil
}

// Match reports whether requestPath matches the compiled pattern.
func (pm PathMatcher) Match(requestPath string) bool {
	requestSegments := splitPath(normalizePath(requestPath))
	if pm.isWildcard {
		if len(requestSegments) < len(pm.segments) {
			return false
		}
	} else if len(requestSegments) != len(pm.segments) {
		return false
	}
	if pm.prefix == "/" && len(pm.segments) == 0 {
		return pm.isWildcard || len(requestSegments) == 0
	}
	for i, patternSegment := range pm.segments {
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

type compiledRoute struct {
	route       Route
	matcher     PathMatcher
	prefix      string
	isWildcard  bool
	segments    []string
	literals    int
	parameters  int
	methods     map[string]struct{}
	allowAll    bool
	targets     []target
	next        *atomic.Uint64
	connections *sync.Map
	ring        []ringEntry
}

type ringEntry struct {
	hash uint64
	url  string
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
	return r.MatchWithIP(method, requestPath, "")
}

// MatchWithIP finds a route and supports IP affinity load balancing strategies.
func (r *Router) MatchWithIP(method, requestPath, clientIP string) (MatchResult, error) {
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
			selectedURL, release := cr.selectTargetURL(clientIP)
			if selectedURL != "" {
				route.UpstreamURL = selectedURL
			}
			return MatchResult{
				Route:       route,
				ForwardPath: cr.rewritePath(cleanPath),
				release:     release,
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
			var manualReintegratedAt string
			if j < len(route.ManualReintegratedAt) {
				manualReintegratedAt = route.ManualReintegratedAt[j]
			}
			records = append(records, health.TargetRecord{
				TargetID:             targetID,
				UpstreamID:           route.UpstreamID,
				UpstreamName:         targetName,
				RouteName:            route.Name,
				URL:                  url,
				State:                state,
				FailbackStrategy:     route.FailbackStrategy,
				ManualReintegratedAt: manualReintegratedAt,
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
	matcher, err := CompilePathPattern(rt.Path)
	if err != nil {
		return compiledRoute{}, err
	}
	pattern := matcher.prefix
	isWildcard := matcher.isWildcard
	segments := matcher.segments
	literals := 0
	parameters := 0
	for _, segment := range segments {
		if isParameterSegment(segment) {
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

	cr := compiledRoute{
		route:       rt,
		matcher:     matcher,
		prefix:      pattern,
		isWildcard:  isWildcard,
		segments:    segments,
		literals:    literals,
		parameters:  parameters,
		methods:     methodSet,
		allowAll:    allowAll,
		targets:     targets,
		next:        &atomic.Uint64{},
		connections: &sync.Map{},
	}
	if strings.EqualFold(rt.Algorithm, "consistent_hash") {
		cr.ring = buildConsistentRing(cr.targets)
	}
	return cr, nil
}

func (cr *compiledRoute) selectTargetURL(clientIP string) (string, func()) {
	if len(cr.targets) == 0 {
		return "", nil
	}

	priority := 0
	for _, target := range cr.targets {
		if target.healthy && (priority == 0 || target.priority < priority) {
			priority = target.priority
		}
	}
	if priority == 0 {
		return "", nil
	}

	eligible := make([]target, 0, len(cr.targets))
	for _, target := range cr.targets {
		if target.healthy && target.priority == priority {
			eligible = append(eligible, target)
		}
	}
	if len(eligible) == 0 {
		return "", nil
	}

	algorithm := strings.ToLower(strings.TrimSpace(cr.route.Algorithm))
	switch algorithm {
	case "round_robin":
		position := int(cr.next.Add(1)-1) % len(eligible)
		return eligible[position].url, nil
	case "weighted_round_robin":
		totalWeight := 0
		for _, target := range eligible {
			totalWeight += target.weight
		}
		position := int(cr.next.Add(1)-1) % totalWeight
		for _, target := range eligible {
			if position < target.weight {
				return target.url, nil
			}
			position -= target.weight
		}
		return eligible[0].url, nil
	case "least_connections":
		selected := eligible[0]
		selectedConnections := cr.connectionCount(selected.url)
		for _, target := range eligible[1:] {
			count := cr.connectionCount(target.url)
			if count < selectedConnections {
				selected = target
				selectedConnections = count
			}
		}
		counter := cr.connectionCounter(selected.url)
		counter.Add(1)
		return selected.url, func() {
			counter.Add(-1)
		}
	case "random":
		index, err := rand.Int(rand.Reader, big.NewInt(int64(len(eligible))))
		if err == nil {
			return eligible[index.Int64()].url, nil
		}
		return eligible[0].url, nil
	case "weighted_random":
		totalWeight := 0
		for _, target := range eligible {
			totalWeight += target.weight
		}
		if totalWeight <= 0 {
			return eligible[0].url, nil
		}
		position, err := rand.Int(rand.Reader, big.NewInt(int64(totalWeight)))
		if err != nil {
			return eligible[0].url, nil
		}
		value := position.Int64()
		for _, target := range eligible {
			value -= int64(target.weight)
			if value < 0 {
				return target.url, nil
			}
		}
		return eligible[0].url, nil
	case "ip_hash":
		if normalized := normalizeClientIP(clientIP); normalized != "" {
			sum := sha256.Sum256([]byte(normalized))
			index := int(sum[0]) % len(eligible)
			return eligible[index].url, nil
		}
		return eligible[0].url, nil
	case "consistent_hash":
		if normalized := normalizeClientIP(clientIP); normalized != "" && len(cr.ring) > 0 {
			sum := sha256.Sum256([]byte(normalized))
			value := uint64(sum[0])<<56 | uint64(sum[1])<<48 | uint64(sum[2])<<40 | uint64(sum[3])<<32 |
				uint64(sum[4])<<24 | uint64(sum[5])<<16 | uint64(sum[6])<<8 | uint64(sum[7])
			i := sort.Search(len(cr.ring), func(i int) bool {
				return cr.ring[i].hash >= value
			})
			if i == len(cr.ring) {
				i = 0
			}
			for attempts := 0; attempts < len(cr.ring); attempts++ {
				targetURL := cr.ring[(i+attempts)%len(cr.ring)].url
				for _, target := range eligible {
					if target.url == targetURL {
						return targetURL, nil
					}
				}
			}
		}
		return eligible[0].url, nil
	}

	totalWeight := 0
	for _, target := range eligible {
		totalWeight += target.weight
	}
	if totalWeight <= 0 {
		return eligible[0].url, nil
	}

	position := 0
	if cr.next != nil {
		position = int(cr.next.Add(1)-1) % totalWeight
	}
	for _, target := range eligible {
		if position < target.weight {
			return target.url, nil
		}
		position -= target.weight
	}
	return eligible[0].url, nil
}

func (cr *compiledRoute) connectionCounter(url string) *atomic.Int64 {
	if cr.connections == nil {
		cr.connections = &sync.Map{}
	}
	value, _ := cr.connections.LoadOrStore(url, &atomic.Int64{})
	return value.(*atomic.Int64)
}

func (cr *compiledRoute) connectionCount(url string) int64 {
	return cr.connectionCounter(url).Load()
}

func normalizeClientIP(raw string) string {
	raw = strings.TrimSpace(raw)
	if raw == "" {
		return ""
	}
	if host, _, err := net.SplitHostPort(raw); err == nil {
		raw = host
	}
	if parsed := net.ParseIP(strings.Trim(raw, "[]")); parsed != nil {
		return parsed.String()
	}
	return ""
}

func buildConsistentRing(targets []target) []ringEntry {
	ring := make([]ringEntry, 0)
	for _, target := range targets {
		if !target.healthy {
			continue
		}
		for replica := 0; replica < 128; replica++ {
			sum := sha256.Sum256([]byte(fmt.Sprintf("%s#%d", target.url, replica)))
			hash := uint64(sum[0])<<56 | uint64(sum[1])<<48 | uint64(sum[2])<<40 | uint64(sum[3])<<32 |
				uint64(sum[4])<<24 | uint64(sum[5])<<16 | uint64(sum[6])<<8 | uint64(sum[7])
			ring = append(ring, ringEntry{hash: hash, url: target.url})
		}
	}
	sort.Slice(ring, func(i, j int) bool {
		return ring[i].hash < ring[j].hash
	})
	return ring
}

func (cr *compiledRoute) matchesPath(requestPath string) bool {
	return cr.matcher.Match(requestPath)
}

func (cr *compiledRoute) matchesMethod(method string) bool {
	if cr.allowAll {
		return true
	}
	_, ok := cr.methods[method]
	return ok
}

func (cr *compiledRoute) rewritePath(requestPath string) string {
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
