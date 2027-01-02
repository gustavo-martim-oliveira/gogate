package controlplane

import (
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"log/slog"
	"net/http"
	"net/netip"
	"sort"
	"strconv"
	"strings"
	"sync/atomic"
	"time"

	"github.com/gustavo-martim-oliveira/gogate/gateway/internal/router"
)

const maxConfigBodyBytes = 16 << 20 // 16 MiB

// RemoteConfig mirrors the payload returned by Laravel's /api/internal/gateway/config endpoint.
type RemoteConfig struct {
	Version             string                  `json:"version"`
	GeneratedAt         string                  `json:"generated_at"`
	SyncIntervalSeconds int                     `json:"sync_interval_seconds"`
	Routes              []RemoteRoute           `json:"routes"`
	Upstreams           []RemoteUpstream        `json:"upstreams"`
	RateLimitPolicies   []RemoteRateLimitPolicy `json:"rate_limit_policies"`
	APIKeys             []RemoteAPIKey          `json:"api_keys"`
	ClientPolicies      []RemoteClientPolicy    `json:"client_policies"`
	TrustedProxies      []string                `json:"trusted_proxies"`
}

// RemoteRoute represents an active route entry from the Control Plane.
type RemoteRoute struct {
	ID                int64    `json:"id"`
	Name              string   `json:"name"`
	Path              string   `json:"path"`
	Methods           []string `json:"methods"`
	UpstreamID        int64    `json:"upstream_id"`
	RateLimitPolicyID *int64   `json:"rate_limit_policy_id"`
	StripPrefix       bool     `json:"strip_prefix"`
	IsActive          bool     `json:"is_active"`
	RequireAPIKey     bool     `json:"require_api_key"`
}

// RemoteUpstream represents an upstream group and its backend targets.
type RemoteUpstream struct {
	ID               int64          `json:"id"`
	Name             string         `json:"name"`
	Algorithm        string         `json:"algorithm"`
	FailbackStrategy string         `json:"failback_strategy"`
	IsActive         bool           `json:"is_active"`
	RequireAPIKey    bool           `json:"require_api_key"`
	Targets          []RemoteTarget `json:"targets"`
}

// RemoteTarget represents a single backend instance inside an upstream.
type RemoteTarget struct {
	ID                     int64   `json:"id"`
	URL                    string  `json:"url"`
	Weight                 int     `json:"weight"`
	IsHealthy              bool    `json:"is_healthy"`
	IsActive               *bool   `json:"is_active"`
	Priority               int     `json:"priority"`
	HealthState            string  `json:"health_state"`
	ManualReintegratedAt   *string `json:"manual_reintegrated_at"`
	RateLimitEnabled       bool    `json:"rate_limit_enabled"`
	RateLimitMaxRequests   int    `json:"rate_limit_max_requests"`
	RateLimitWindowSeconds int    `json:"rate_limit_window_seconds"`
}

// RemoteRateLimitPolicy represents a rate limiting policy assigned to routes.
type RemoteRateLimitPolicy struct {
	ID            int64  `json:"id"`
	Name          string `json:"name"`
	MaxRequests   int    `json:"max_requests"`
	WindowSeconds int    `json:"window_seconds"`
	IsActive      bool   `json:"is_active"`
}

// RemoteAPIKey represents hashed API key metadata for consumer authentication.
type RemoteAPIKey struct {
	ID             int64   `json:"id"`
	APIClientID    int64   `json:"api_client_id"`
	ClientName     string  `json:"client_name"`
	ClientIsActive bool    `json:"client_is_active"`
	KeyHash        string  `json:"key_hash"`
	IsActive       bool    `json:"is_active"`
	ExpiresAt      *string `json:"expires_at"`
}

// RemoteClientPolicy represents optional restrictive access rules for an API client.
// Pointer slices distinguish an unrestricted dimension (nil) from an explicit empty restriction (deny all).
type RemoteClientPolicy struct {
	APIClientID        int64     `json:"api_client_id"`
	IsActive           bool      `json:"is_active"`
	AllowedUpstreamIDs *[]int64  `json:"allowed_upstream_ids"`
	AllowedRouteIDs    *[]int64  `json:"allowed_route_ids"`
	AllowedMethods     *[]string `json:"allowed_methods"`
	AllowedPaths       *[]string `json:"allowed_paths"`
}

// ClientPolicy is the compiled, immutable view of a client's access restrictions.
type ClientPolicy struct {
	APIClientID         int64
	IsActive            bool
	AllowedUpstreamIDs  map[int64]struct{}
	AllowedRouteIDs     map[int64]struct{}
	AllowedMethods      map[string]struct{}
	AllowedPathMatchers []router.PathMatcher
}

// Snapshot is an immutable, validated in-memory view of the gateway configuration.
type Snapshot struct {
	Version         string
	GeneratedAt     time.Time
	Routes          []router.Route
	Upstreams       map[int64]RemoteUpstream
	Policies        map[int64]RemoteRateLimitPolicy
	APIKeysByHash   map[string]APIKeyRecord
	ClientPolicies  map[int64]ClientPolicy
	TrustedProxies  []netip.Prefix
}

// APIKeyRecord stores parsed API key data indexed by SHA-256 hash.
type APIKeyRecord struct {
	ID             int64
	APIClientID    int64
	ClientName     string
	ClientIsActive bool
	KeyHash        string
	IsActive       bool
	ExpiresAt      *time.Time
}

// Syncer fetches configuration snapshots from Laravel and applies them atomically without blocking traffic.
type Syncer struct {
	client   *http.Client
	baseURL  string
	token    string
	interval time.Duration
	router   *router.Router
	logger   *slog.Logger
	snapshot atomic.Pointer[Snapshot]
}

// NewSyncer creates a Control Plane synchronization worker.
func NewSyncer(baseURL, token string, interval time.Duration, rtr *router.Router, logger *slog.Logger) *Syncer {
	if interval <= 0 {
		interval = 30 * time.Second
	}
	return &Syncer{
		client: &http.Client{
			Timeout: 10 * time.Second,
		},
		baseURL:  strings.TrimRight(baseURL, "/"),
		token:    token,
		interval: interval,
		router:   rtr,
		logger:   logger,
	}
}

// CurrentSnapshot returns the latest valid configuration snapshot in memory.
func (s *Syncer) CurrentSnapshot() *Snapshot {
	return s.snapshot.Load()
}

// SyncOnce fetches, validates, and atomically applies a configuration snapshot.
// If any step fails, the previous valid snapshot remains untouched.
func (s *Syncer) SyncOnce(ctx context.Context) error {
	if s.baseURL == "" || s.token == "" {
		return errors.New("control plane url or internal token is empty")
	}

	endpoint := s.baseURL + "/api/internal/gateway/config"
	req, err := http.NewRequestWithContext(ctx, http.MethodGet, endpoint, nil)
	if err != nil {
		return fmt.Errorf("build config request: %w", err)
	}
	req.Header.Set("Authorization", "Bearer "+s.token)
	req.Header.Set("Accept", "application/json")

	resp, err := s.client.Do(req)
	if err != nil {
		return fmt.Errorf("request control plane config: %w", err)
	}
	defer resp.Body.Close()

	if resp.StatusCode != http.StatusOK {
		return fmt.Errorf("control plane returned unexpected status %d", resp.StatusCode)
	}

	body, err := io.ReadAll(io.LimitReader(resp.Body, maxConfigBodyBytes))
	if err != nil {
		return fmt.Errorf("read config response: %w", err)
	}

	var remote RemoteConfig
	if err := json.Unmarshal(body, &remote); err != nil {
		return fmt.Errorf("decode config json: %w", err)
	}

	if prev := s.snapshot.Load(); prev != nil && prev.Version == remote.Version && remote.Version != "" {
		return nil
	}

	snap, err := BuildSnapshot(remote)
	if err != nil {
		return fmt.Errorf("validate config snapshot: %w", err)
	}

	if err := s.router.UpdateRoutes(snap.Routes); err != nil {
		return fmt.Errorf("apply snapshot routes: %w", err)
	}

	s.snapshot.Store(snap)
	s.logger.Info("control plane configuration synchronized",
		"version", snap.Version,
		"routes", len(snap.Routes),
		"upstreams", len(snap.Upstreams),
		"api_keys", len(snap.APIKeysByHash),
		"client_policies", len(snap.ClientPolicies),
	)

	return nil
}

// Start executes an immediate sync attempt and keeps refreshing periodically until ctx is canceled.
func (s *Syncer) Start(ctx context.Context) {
	if err := s.SyncOnce(ctx); err != nil {
		s.logger.Warn("initial control plane sync failed; will retry", "error", err)
	}

	ticker := time.NewTicker(s.interval)
	defer ticker.Stop()

	for {
		select {
		case <-ctx.Done():
			return
		case <-ticker.C:
			if err := s.SyncOnce(ctx); err != nil {
				s.logger.Error("periodic control plane sync failed; preserving last valid snapshot", "error", err)
			}
		}
	}
}

// BuildSnapshot validates remote config fields and compiles an immutable Snapshot.
func BuildSnapshot(remote RemoteConfig) (*Snapshot, error) {
	if strings.TrimSpace(remote.Version) == "" {
		return nil, errors.New("missing config version")
	}

	generatedAt := time.Now().UTC()
	if remote.GeneratedAt != "" {
		if parsed, err := time.Parse(time.RFC3339, remote.GeneratedAt); err == nil {
			generatedAt = parsed
		}
	}

	upstreams := make(map[int64]RemoteUpstream, len(remote.Upstreams))
	for _, up := range remote.Upstreams {
		if !up.IsActive {
			continue
		}
		for _, t := range up.Targets {
			if t.IsActive != nil && !*t.IsActive {
				continue
			}
			if strings.TrimSpace(t.URL) == "" {
				return nil, fmt.Errorf("upstream %q contains target with empty url", up.Name)
			}
			if t.Weight < 1 {
				return nil, fmt.Errorf("upstream %q contains target with invalid weight %d", up.Name, t.Weight)
			}
		}
		upstreams[up.ID] = up
	}

	policies := make(map[int64]RemoteRateLimitPolicy, len(remote.RateLimitPolicies))
	for _, p := range remote.RateLimitPolicies {
		if !p.IsActive {
			continue
		}
		if p.MaxRequests <= 0 || p.WindowSeconds <= 0 {
			return nil, fmt.Errorf("rate limit policy %q has non-positive limits", p.Name)
		}
		policies[p.ID] = p
	}

	keys := make(map[string]APIKeyRecord, len(remote.APIKeys))
	for _, k := range remote.APIKeys {
		if !k.IsActive || !k.ClientIsActive {
			continue
		}
		hash := strings.TrimSpace(k.KeyHash)
		if hash == "" {
			return nil, fmt.Errorf("api key %d has empty key_hash", k.ID)
		}
		var expiresAt *time.Time
		if k.ExpiresAt != nil && *k.ExpiresAt != "" {
			parsed, err := time.Parse(time.RFC3339, *k.ExpiresAt)
			if err != nil {
				return nil, fmt.Errorf("api key %d has invalid expires_at: %w", k.ID, err)
			}
			expiresAt = &parsed
		}
		keys[hash] = APIKeyRecord{
			ID:             k.ID,
			APIClientID:    k.APIClientID,
			ClientName:     k.ClientName,
			ClientIsActive: k.ClientIsActive,
			KeyHash:        hash,
			IsActive:       k.IsActive,
			ExpiresAt:      expiresAt,
		}
	}

	routes := make([]router.Route, 0, len(remote.Routes))
	for _, rt := range remote.Routes {
		if !rt.IsActive {
			continue
		}
		up, ok := upstreams[rt.UpstreamID]
		if !ok {
			continue
		}
		activeTargets := make([]RemoteTarget, 0, len(up.Targets))
		for _, target := range up.Targets {
			if target.IsActive == nil || *target.IsActive {
				activeTargets = append(activeTargets, target)
			}
		}
		sort.SliceStable(activeTargets, func(i, j int) bool {
			left, right := activeTargets[i].Priority, activeTargets[j].Priority
			if left <= 0 {
				left = 100
			}
			if right <= 0 {
				right = 100
			}
			if left != right {
				return left < right
			}
			return activeTargets[i].ID < activeTargets[j].ID
		})
		primaryURL := selectPrimaryTargetURL(activeTargets)
		if primaryURL == "" {
			for _, target := range activeTargets {
				if strings.TrimSpace(target.URL) != "" {
					primaryURL = target.URL
					break
				}
			}
		}
		if primaryURL == "" {
			primaryURL = ""
		}
		healthyTargets := make([]string, 0, len(activeTargets))
		targetWeights := make([]int, 0, len(activeTargets))
		targetIDs := make([]string, 0, len(activeTargets))
		targetNames := make([]string, 0, len(activeTargets))
		targetHealthy := make([]bool, 0, len(activeTargets))
		targetStates := make([]string, 0, len(activeTargets))
		targetPriorities := make([]int, 0, len(activeTargets))
		targetRateLimitEnabled := make([]bool, 0, len(activeTargets))
		targetRateLimitMaxRequests := make([]int, 0, len(activeTargets))
		targetRateLimitWindowSeconds := make([]int, 0, len(activeTargets))
		targetManualReintegratedAt := make([]string, 0, len(activeTargets))
		for _, target := range activeTargets {
			healthyTargets = append(healthyTargets, target.URL)
			targetWeights = append(targetWeights, target.Weight)
			targetIDs = append(targetIDs, strconv.FormatInt(target.ID, 10))
			targetNames = append(targetNames, up.Name)
			healthState := strings.ToUpper(strings.TrimSpace(target.HealthState))
			healthy := target.IsHealthy && (healthState == "" || healthState == "HEALTHY" || healthState == "UNKNOWN")
			targetHealthy = append(targetHealthy, healthy)
			if healthState == "" {
				healthState = "HEALTHY"
				if !healthy {
					healthState = "UNHEALTHY"
				}
			}
			targetStates = append(targetStates, healthState)
			priority := target.Priority
			if priority <= 0 {
				priority = 100
			}
			targetPriorities = append(targetPriorities, priority)
			targetRateLimitEnabled = append(targetRateLimitEnabled, target.RateLimitEnabled)
			targetRateLimitMaxRequests = append(targetRateLimitMaxRequests, target.RateLimitMaxRequests)
			targetRateLimitWindowSeconds = append(targetRateLimitWindowSeconds, target.RateLimitWindowSeconds)
			reintegratedAt := ""
			if target.ManualReintegratedAt != nil {
				reintegratedAt = *target.ManualReintegratedAt
			}
			targetManualReintegratedAt = append(targetManualReintegratedAt, reintegratedAt)
		}
		rateLimitPolicyID := ""
		if rt.RateLimitPolicyID != nil {
			rateLimitPolicyID = strconv.FormatInt(*rt.RateLimitPolicyID, 10)
		}

		routes = append(routes, router.Route{
			ID:                           strconv.FormatInt(rt.ID, 10),
			Name:                         rt.Name,
			Path:                         rt.Path,
			Methods:                      rt.Methods,
			UpstreamID:                   strconv.FormatInt(rt.UpstreamID, 10),
			UpstreamName:                 up.Name,
			UpstreamURL:                  primaryURL,
			UpstreamURLs:                 healthyTargets,
			TargetWeights:                targetWeights,
			TargetIDs:                    targetIDs,
			TargetNames:                  targetNames,
			TargetHealthy:                targetHealthy,
			TargetStates:                 targetStates,
			TargetPriorities:             targetPriorities,
			TargetRateLimitEnabled:       targetRateLimitEnabled,
			TargetRateLimitMaxRequests:   targetRateLimitMaxRequests,
			TargetRateLimitWindowSeconds: targetRateLimitWindowSeconds,
			Algorithm:                    up.Algorithm,
			FailbackStrategy:             normalizeFailbackStrategy(up.FailbackStrategy),
			ManualReintegratedAt:         targetManualReintegratedAt,
			RequireAPIKey:                rt.RequireAPIKey || up.RequireAPIKey,
			RateLimitPolicyID:            rateLimitPolicyID,
			StripPrefix:                  rt.StripPrefix,
			IsActive:                     rt.IsActive,
		})
	}

	clientPolicies, err := compileClientPolicies(remote.ClientPolicies)
	if err != nil {
		return nil, err
	}

	trustedProxies, err := compileTrustedProxies(remote.TrustedProxies)
	if err != nil {
		return nil, err
	}

	return &Snapshot{
		Version:        remote.Version,
		GeneratedAt:    generatedAt,
		Routes:         routes,
		Upstreams:      upstreams,
		Policies:       policies,
		APIKeysByHash:  keys,
		ClientPolicies: clientPolicies,
		TrustedProxies: trustedProxies,
	}, nil
}

func normalizeFailbackStrategy(raw string) string {
	switch strings.ToLower(strings.TrimSpace(raw)) {
	case "immediate", "manual":
		return strings.ToLower(strings.TrimSpace(raw))
	default:
		return "gradual"
	}
}

func compileTrustedProxies(raw []string) ([]netip.Prefix, error) {
	prefixes := make([]netip.Prefix, 0, len(raw))
	for _, entry := range raw {
		trimmed := strings.TrimSpace(entry)
		if trimmed == "" {
			continue
		}
		if strings.Contains(trimmed, "/") {
			prefix, err := netip.ParsePrefix(trimmed)
			if err != nil {
				return nil, fmt.Errorf("invalid trusted proxy cidr %q: %w", trimmed, err)
			}
			prefixes = append(prefixes, prefix)
			continue
		}
		addr, err := netip.ParseAddr(trimmed)
		if err != nil {
			return nil, fmt.Errorf("invalid trusted proxy ip %q: %w", trimmed, err)
		}
		addr = addr.Unmap()
		prefixes = append(prefixes, netip.PrefixFrom(addr, addr.BitLen()))
	}
	return prefixes, nil
}

func compileClientPolicies(remote []RemoteClientPolicy) (map[int64]ClientPolicy, error) {
	compiled := make(map[int64]ClientPolicy, len(remote))
	validMethods := map[string]struct{}{
		"GET": {}, "POST": {}, "PUT": {}, "PATCH": {}, "DELETE": {}, "OPTIONS": {}, "HEAD": {},
	}

	for _, raw := range remote {
		if raw.APIClientID <= 0 {
			return nil, errors.New("client policy has invalid api_client_id")
		}
		if _, exists := compiled[raw.APIClientID]; exists {
			return nil, fmt.Errorf("duplicate client policy for api_client_id %d", raw.APIClientID)
		}
		if !raw.IsActive {
			continue
		}

		policy := ClientPolicy{
			APIClientID: raw.APIClientID,
			IsActive:    true,
		}

		if raw.AllowedUpstreamIDs != nil {
			policy.AllowedUpstreamIDs = make(map[int64]struct{}, len(*raw.AllowedUpstreamIDs))
			for _, id := range *raw.AllowedUpstreamIDs {
				if id <= 0 {
					return nil, fmt.Errorf("client policy %d has invalid upstream id %d", raw.APIClientID, id)
				}
				policy.AllowedUpstreamIDs[id] = struct{}{}
			}
		}
		if raw.AllowedRouteIDs != nil {
			policy.AllowedRouteIDs = make(map[int64]struct{}, len(*raw.AllowedRouteIDs))
			for _, id := range *raw.AllowedRouteIDs {
				if id <= 0 {
					return nil, fmt.Errorf("client policy %d has invalid route id %d", raw.APIClientID, id)
				}
				policy.AllowedRouteIDs[id] = struct{}{}
			}
		}
		if raw.AllowedMethods != nil {
			policy.AllowedMethods = make(map[string]struct{}, len(*raw.AllowedMethods))
			for _, method := range *raw.AllowedMethods {
				upper := strings.ToUpper(strings.TrimSpace(method))
				if _, ok := validMethods[upper]; !ok {
					return nil, fmt.Errorf("client policy %d has invalid HTTP method %q", raw.APIClientID, method)
				}
				policy.AllowedMethods[upper] = struct{}{}
			}
		}
		if raw.AllowedPaths != nil {
			policy.AllowedPathMatchers = make([]router.PathMatcher, 0, len(*raw.AllowedPaths))
			for _, pattern := range *raw.AllowedPaths {
				matcher, err := router.CompilePathPattern(pattern)
				if err != nil {
					return nil, fmt.Errorf("client policy %d has invalid path %q: %w", raw.APIClientID, pattern, err)
				}
				policy.AllowedPathMatchers = append(policy.AllowedPathMatchers, matcher)
			}
		}

		compiled[raw.APIClientID] = policy
	}

	return compiled, nil
}

func selectPrimaryTargetURL(targets []RemoteTarget) string {
	for _, t := range targets {
		state := strings.ToUpper(strings.TrimSpace(t.HealthState))
		if t.IsHealthy && (state == "" || state == "HEALTHY" || state == "UNKNOWN") {
			return t.URL
		}
	}
	return ""
}
