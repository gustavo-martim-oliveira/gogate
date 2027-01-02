package health

import (
	"context"
	"crypto/rand"
	"encoding/hex"
	"encoding/json"
	"log/slog"
	"net/http"
	"sort"
	"strings"
	"sync"
	"time"

	"github.com/redis/go-redis/v9"
)

type UpstreamState string

const (
	StateUnknown    UpstreamState = "UNKNOWN"
	StateHealthy    UpstreamState = "HEALTHY"
	StateUnhealthy  UpstreamState = "UNHEALTHY"
	StateRecovering UpstreamState = "RECOVERING"
)

type CircuitState string

const (
	CircuitClosed   CircuitState = "CLOSED"
	CircuitOpen     CircuitState = "OPEN"
	CircuitHalfOpen CircuitState = "HALF_OPEN"
)

type TargetRecord struct {
	TargetID           string
	UpstreamID         string
	UpstreamName       string
	RouteName          string
	URL                string
	State                    UpstreamState
	Circuit                  CircuitState
	FailbackStrategy         string
	ManualReintegratedAt     string
	lastManualReintegration  time.Time
	ConsecutiveFails         int
	RecoverySuccesses  int
	LastCheck          time.Time
	LastLatency        time.Duration
	LastError          string
	LastRecovery       time.Time
	OpenedAt           time.Time
	TotalRequests      uint64
	SuccessfulRequests uint64
	ErrorRequests      uint64
	InProgress         uint64
	Timeouts           uint64
	ConnectionFailures uint64
	FailoverAttempts   uint64
	LatencySamples     []int64
}

type Options struct {
	FailureThreshold  int
	OpenDuration      time.Duration
	HalfOpenAttempts  int
	RecoverySuccesses int
	CheckInterval     time.Duration
	CheckTimeout      time.Duration
	RedisAddr         string
	RedisPassword     string
	RedisDB           int
}

type Manager struct {
	mu               sync.RWMutex
	targets          map[string]*TargetRecord
	halfOpenAttempts map[string]int
	options          Options
	logger           *slog.Logger
	redis            *redis.Client
	httpClient       *http.Client
}

type OperationalEvent struct {
	EventID             string        `json:"event_id"`
	Type                string        `json:"type"`
	Severity            string        `json:"severity"`
	UpstreamID          string        `json:"upstream_id"`
	UpstreamName        string        `json:"upstream_name"`
	TargetID            string        `json:"target_id,omitempty"`
	TargetURL           string        `json:"target_url"`
	RouteName           string        `json:"route_name,omitempty"`
	RequestID           string        `json:"request_id,omitempty"`
	AlternateURL        string        `json:"alternate_url,omitempty"`
	Attempts            int           `json:"attempts,omitempty"`
	Result              string        `json:"result,omitempty"`
	Error               string        `json:"error,omitempty"`
	State               UpstreamState `json:"state,omitempty"`
	ConsecutiveFailures int           `json:"consecutive_failures,omitempty"`
	LastCheckAt         string        `json:"last_check_at,omitempty"`
	LastLatencyMS       int64         `json:"last_latency_ms,omitempty"`
	CreatedAt           string        `json:"created_at"`
}

func New(options Options, logger *slog.Logger) *Manager {
	if options.FailureThreshold <= 0 {
		options.FailureThreshold = 3
	}
	if options.OpenDuration <= 0 {
		options.OpenDuration = 30 * time.Second
	}
	if options.HalfOpenAttempts <= 0 {
		options.HalfOpenAttempts = 1
	}
	if options.RecoverySuccesses <= 0 {
		options.RecoverySuccesses = 2
	}
	if options.CheckInterval <= 0 {
		options.CheckInterval = 15 * time.Second
	}
	if options.CheckTimeout <= 0 {
		options.CheckTimeout = 2 * time.Second
	}

	var redisClient *redis.Client
	if options.RedisAddr != "" {
		redisClient = redis.NewClient(&redis.Options{
			Addr:     options.RedisAddr,
			Password: options.RedisPassword,
			DB:       options.RedisDB,
		})
	}

	return &Manager{
		targets:          make(map[string]*TargetRecord),
		halfOpenAttempts: make(map[string]int),
		options:          options,
		logger:           logger,
		redis:            redisClient,
		httpClient:       &http.Client{Timeout: options.CheckTimeout},
	}
}

func (m *Manager) Close() {
	if m.redis != nil {
		_ = m.redis.Close()
	}
}

func (m *Manager) SyncTargets(targets []TargetRecord) {
	m.mu.Lock()
	defer m.mu.Unlock()

	activeURLs := make(map[string]struct{}, len(targets))
	for _, incoming := range targets {
		if strings.TrimSpace(incoming.URL) == "" {
			continue
		}
		activeURLs[incoming.URL] = struct{}{}
		if existing, ok := m.targets[incoming.URL]; ok {
			existing.TargetID = incoming.TargetID
			existing.UpstreamID = incoming.UpstreamID
			existing.UpstreamName = incoming.UpstreamName
			existing.RouteName = incoming.RouteName
			if incoming.FailbackStrategy != "" {
				existing.FailbackStrategy = incoming.FailbackStrategy
			}
			if incoming.ManualReintegratedAt != "" {
				if parsed, err := time.Parse(time.RFC3339, incoming.ManualReintegratedAt); err == nil {
					if parsed.After(existing.lastManualReintegration) && (existing.State == StateRecovering || existing.State == StateUnhealthy) {
						existing.lastManualReintegration = parsed
						existing.State = StateHealthy
						existing.Circuit = CircuitClosed
						existing.ConsecutiveFails = 0
						existing.RecoverySuccesses = 0
						existing.LastRecovery = time.Now().UTC()
					}
				}
			}
			continue
		}
		state := incoming.State
		if state != StateUnhealthy && state != StateRecovering {
			state = StateHealthy
		}
		strategy := incoming.FailbackStrategy
		if strategy == "" {
			strategy = "gradual"
		}
		var lastManual time.Time
		if incoming.ManualReintegratedAt != "" {
			if parsed, err := time.Parse(time.RFC3339, incoming.ManualReintegratedAt); err == nil {
				lastManual = parsed
			}
		}
		m.targets[incoming.URL] = &TargetRecord{
			TargetID:                incoming.TargetID,
			UpstreamID:              incoming.UpstreamID,
			UpstreamName:            incoming.UpstreamName,
			RouteName:               incoming.RouteName,
			URL:                     incoming.URL,
			State:                   state,
			Circuit:                 CircuitClosed,
			FailbackStrategy:        strategy,
			lastManualReintegration: lastManual,
			ConsecutiveFails:        0,
		}
	}
	for url := range m.targets {
		if _, active := activeURLs[url]; !active {
			delete(m.targets, url)
			delete(m.halfOpenAttempts, url)
		}
	}
}

// RecordTargetRequestStart increments the live in-progress count for a target.
func (m *Manager) RecordTargetRequestStart(url string) {
	m.mu.Lock()
	defer m.mu.Unlock()
	record, ok := m.targets[url]
	if !ok {
		record = &TargetRecord{URL: url, State: StateUnknown, Circuit: CircuitClosed}
		m.targets[url] = record
	}
	record.InProgress++
	record.TotalRequests++
}

// RecordTargetResult updates live target metrics after an upstream attempt completes.
func (m *Manager) RecordTargetResult(url string, successful bool, latency time.Duration, timeoutFailure bool, connectionFailure bool, failover bool) {
	m.mu.Lock()
	defer m.mu.Unlock()
	record, ok := m.targets[url]
	if !ok {
		record = &TargetRecord{URL: url, State: StateUnknown, Circuit: CircuitClosed}
		m.targets[url] = record
	}
	if record.InProgress > 0 {
		record.InProgress--
	}
	if successful {
		record.SuccessfulRequests++
	} else {
		record.ErrorRequests++
	}
	if timeoutFailure {
		record.Timeouts++
	}
	if connectionFailure {
		record.ConnectionFailures++
	}
	if failover {
		record.FailoverAttempts++
	}
	sample := latency.Milliseconds()
	if len(record.LatencySamples) >= 1024 {
		copy(record.LatencySamples, record.LatencySamples[1:])
		record.LatencySamples[len(record.LatencySamples)-1] = sample
	} else {
		record.LatencySamples = append(record.LatencySamples, sample)
	}
}

// TargetMetricsSnapshot returns a copy of live per-target metrics for Prometheus exposure.
func (m *Manager) TargetMetricsSnapshot() []TargetRecord {
	m.mu.RLock()
	defer m.mu.RUnlock()
	records := make([]TargetRecord, 0, len(m.targets))
	for _, record := range m.targets {
		copyRecord := *record
		copyRecord.LatencySamples = append([]int64(nil), record.LatencySamples...)
		records = append(records, copyRecord)
	}
	sort.Slice(records, func(i, j int) bool {
		return records[i].URL < records[j].URL
	})
	return records
}

func (m *Manager) Allowed(url string) bool {
	m.mu.Lock()
	defer m.mu.Unlock()

	record, ok := m.targets[url]
	if !ok {
		return true
	}
	if record.State == StateRecovering {
		return false
	}
	if record.Circuit == CircuitOpen {
		if record.OpenedAt.IsZero() || time.Since(record.OpenedAt) < m.options.OpenDuration {
			return false
		}
		record.Circuit = CircuitHalfOpen
		record.OpenedAt = time.Time{}
		m.halfOpenAttempts[url] = 0
	}
	if record.Circuit == CircuitHalfOpen {
		if m.halfOpenAttempts[url] >= m.options.HalfOpenAttempts {
			return false
		}
		m.halfOpenAttempts[url]++
		return true
	}
	return record.State != StateUnhealthy && record.State != StateRecovering
}

func (m *Manager) RecordFailure(url, requestID, errMessage string) bool {
	m.mu.Lock()
	record, ok := m.targets[url]
	if !ok {
		record = &TargetRecord{URL: url, State: StateUnknown, Circuit: CircuitClosed}
		m.targets[url] = record
	}
	record.ConsecutiveFails++
	record.LastError = errMessage
	record.LastCheck = time.Now().UTC()
	record.RecoverySuccesses = 0
	changed := false

	if record.ConsecutiveFails >= m.options.FailureThreshold {
		if record.State != StateUnhealthy || record.Circuit != CircuitOpen {
			record.State = StateUnhealthy
			record.Circuit = CircuitOpen
			record.OpenedAt = time.Now().UTC()
			changed = true
		}
	}
	snapshot := *record
	m.mu.Unlock()

	if changed {
		m.publish(OperationalEvent{
			Type:                "upstream_unavailable",
			Severity:            "critical",
			UpstreamID:          snapshot.UpstreamID,
			UpstreamName:        snapshot.UpstreamName,
			TargetID:            snapshot.TargetID,
			TargetURL:           snapshot.URL,
			RouteName:           snapshot.RouteName,
			RequestID:           requestID,
			Error:               errMessage,
			State:               snapshot.State,
			ConsecutiveFailures: snapshot.ConsecutiveFails,
			LastCheckAt:         snapshot.LastCheck.Format(time.RFC3339),
			LastLatencyMS:       snapshot.LastLatency.Milliseconds(),
			CreatedAt:           time.Now().UTC().Format(time.RFC3339),
		})
	}
	return changed
}

func (m *Manager) RecordSuccess(url, requestID string) bool {
	m.mu.Lock()
	record, ok := m.targets[url]
	if !ok {
		record = &TargetRecord{URL: url, State: StateHealthy, Circuit: CircuitClosed}
		m.targets[url] = record
	}
	wasUnavailable := record.State == StateUnhealthy || record.State == StateRecovering
	record.ConsecutiveFails = 0
	record.LastError = ""
	record.LastCheck = time.Now().UTC()
	recoveringChanged := record.State == StateUnhealthy

	if record.State == StateUnhealthy || record.State == StateRecovering ||
		record.Circuit == CircuitHalfOpen || record.Circuit == CircuitOpen {
		strategy := strings.ToLower(strings.TrimSpace(record.FailbackStrategy))
		switch strategy {
		case "immediate":
			record.State = StateHealthy
			record.Circuit = CircuitClosed
			record.RecoverySuccesses = 0
			record.LastRecovery = time.Now().UTC()
		case "manual":
			record.RecoverySuccesses++
			record.State = StateRecovering
			// Stay in RECOVERING until an administrator triggers manual reintegration.
		default: // "gradual"
			record.RecoverySuccesses++
			record.State = StateRecovering
			if record.RecoverySuccesses >= m.options.RecoverySuccesses &&
				(record.OpenedAt.IsZero() || time.Since(record.OpenedAt) >= m.options.OpenDuration) {
				record.State = StateHealthy
				record.Circuit = CircuitClosed
				record.RecoverySuccesses = 0
				record.LastRecovery = time.Now().UTC()
			}
		}
	} else if record.State != StateHealthy {
		record.State = StateHealthy
		record.Circuit = CircuitClosed
		record.LastRecovery = time.Now().UTC()
	}
	snapshot := *record
	recovered := wasUnavailable && snapshot.State == StateHealthy
	m.mu.Unlock()

	if recoveringChanged && !recovered {
		m.publish(OperationalEvent{
			Type:                "upstream_recovering",
			Severity:            "info",
			UpstreamID:          snapshot.UpstreamID,
			UpstreamName:        snapshot.UpstreamName,
			TargetID:            snapshot.TargetID,
			TargetURL:           snapshot.URL,
			RouteName:           snapshot.RouteName,
			RequestID:           requestID,
			State:               snapshot.State,
			ConsecutiveFailures: snapshot.ConsecutiveFails,
			LastCheckAt:         snapshot.LastCheck.Format(time.RFC3339),
			LastLatencyMS:       snapshot.LastLatency.Milliseconds(),
			CreatedAt:           time.Now().UTC().Format(time.RFC3339),
		})
	}

	if recovered {
		m.publish(OperationalEvent{
			Type:                "upstream_recovered",
			Severity:            "info",
			UpstreamID:          snapshot.UpstreamID,
			UpstreamName:        snapshot.UpstreamName,
			TargetID:            snapshot.TargetID,
			TargetURL:           snapshot.URL,
			RouteName:           snapshot.RouteName,
			RequestID:           requestID,
			Result:              "healthy",
			State:               snapshot.State,
			ConsecutiveFailures: snapshot.ConsecutiveFails,
			LastCheckAt:         snapshot.LastCheck.Format(time.RFC3339),
			LastLatencyMS:       snapshot.LastLatency.Milliseconds(),
			CreatedAt:           time.Now().UTC().Format(time.RFC3339),
		})
	}
	return recovered
}

func (m *Manager) PublishFailover(routeName, upstreamName, targetURL, alternateURL, requestID, result string, attempts int) {
	upstreamID := ""
	targetID := ""
	m.mu.RLock()
	if record, ok := m.targets[targetURL]; ok {
		upstreamID = record.UpstreamID
		targetID = record.TargetID
	}
	m.mu.RUnlock()
	m.publish(OperationalEvent{
		Type:         "failover_executed",
		Severity:     "warning",
		UpstreamID:   upstreamID,
		UpstreamName: upstreamName,
		TargetID:     targetID,
		TargetURL:    targetURL,
		RouteName:    routeName,
		RequestID:    requestID,
		AlternateURL: alternateURL,
		Attempts:     attempts,
		Result:       result,
		CreatedAt:    time.Now().UTC().Format(time.RFC3339),
	})
}

func (m *Manager) PublishNoHealthy(routeName, upstreamName, requestID, errMessage string) {
	m.PublishNoHealthyForRoute(routeName, "", upstreamName, requestID, errMessage)
}

func (m *Manager) PublishNoHealthyForRoute(routeName, upstreamID, upstreamName, requestID, errMessage string) {
	m.publish(OperationalEvent{
		Type:         "no_healthy_destination",
		Severity:     "critical",
		UpstreamID:   upstreamID,
		UpstreamName: upstreamName,
		RouteName:    routeName,
		RequestID:    requestID,
		Error:        errMessage,
		CreatedAt:    time.Now().UTC().Format(time.RFC3339),
	})
}

func (m *Manager) Start(ctx context.Context, rtr interface{ Routes() []TargetRecord }) {
	ticker := time.NewTicker(m.options.CheckInterval)
	defer ticker.Stop()

	m.checkRoutes(ctx, rtr)
	for {
		select {
		case <-ctx.Done():
			return
		case <-ticker.C:
			m.checkRoutes(ctx, rtr)
		}
	}
}

func (m *Manager) checkRoutes(ctx context.Context, rtr interface{ Routes() []TargetRecord }) {
	targets := rtr.Routes()
	m.SyncTargets(targets)
	semaphore := make(chan struct{}, 16)
	var wait sync.WaitGroup
	for _, target := range targets {
		select {
		case <-ctx.Done():
			wait.Wait()
			return
		case semaphore <- struct{}{}:
		}
		wait.Add(1)
		go func(target TargetRecord) {
			defer wait.Done()
			defer func() { <-semaphore }()
			m.checkTarget(ctx, target)
		}(target)
	}
	wait.Wait()
}

func (m *Manager) checkTarget(ctx context.Context, target TargetRecord) {
	checkCtx, cancel := context.WithTimeout(ctx, m.options.CheckTimeout)
	defer cancel()

	start := time.Now()
	req, err := http.NewRequestWithContext(checkCtx, http.MethodGet, strings.TrimRight(target.URL, "/")+"/health", nil)
	if err != nil {
		m.RecordFailure(target.URL, "", err.Error())
		return
	}
	resp, err := m.httpClient.Do(req)
	latency := time.Since(start)
	m.mu.Lock()
	if record, ok := m.targets[target.URL]; ok {
		record.LastLatency = latency
		record.LastCheck = time.Now().UTC()
	}
	m.mu.Unlock()
	if err != nil {
		m.RecordFailure(target.URL, "", err.Error())
		return
	}
	defer resp.Body.Close()

	if resp.StatusCode >= 500 {
		m.RecordFailure(target.URL, "", "health check returned "+resp.Status)
		return
	}
	m.RecordSuccess(target.URL, "")
}

func (m *Manager) publish(event OperationalEvent) {
	if m.redis == nil {
		return
	}
	ctx, cancel := context.WithTimeout(context.Background(), 2*time.Second)
	defer cancel()
	event.EventID = newEventID()
	payload, err := json.Marshal(event)
	if err != nil {
		return
	}
	pipe := m.redis.TxPipeline()
	pipe.RPush(ctx, "gogate:operational-events", payload)
	if _, err := pipe.Exec(ctx); err != nil {
		m.logger.Warn("failed to publish operational event", "type", event.Type, "error", err)
	}
}

func newEventID() string {
	var raw [16]byte
	if _, err := rand.Read(raw[:]); err != nil {
		return time.Now().UTC().Format("20060102150405.000000000")
	}
	return hex.EncodeToString(raw[:])
}
