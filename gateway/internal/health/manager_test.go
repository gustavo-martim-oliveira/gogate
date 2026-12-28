package health

import (
	"io"
	"log/slog"
	"testing"
	"time"
)

func TestCircuitBreakerOpensAndRecoversAfterSuccessfulChecks(t *testing.T) {
	logger := slog.New(slog.NewTextHandler(io.Discard, nil))
	manager := New(Options{
		FailureThreshold:  2,
		OpenDuration:      50 * time.Millisecond,
		HalfOpenAttempts:  1,
		RecoverySuccesses: 2,
		CheckInterval:     time.Minute,
		CheckTimeout:      time.Second,
	}, logger)

	const targetURL = "http://primary.local"
	manager.SyncTargets([]TargetRecord{{
		TargetID:     "1",
		UpstreamID:   "10",
		UpstreamName: "Primary",
		RouteName:    "users",
		URL:          targetURL,
		State:        StateHealthy,
	}})

	manager.RecordFailure(targetURL, "req-1", "connection refused")
	if !manager.Allowed(targetURL) {
		t.Fatal("expected circuit to remain closed and allow traffic below failure threshold")
	}
	manager.RecordFailure(targetURL, "req-2", "connection refused")

	if manager.Allowed(targetURL) {
		t.Fatal("expected circuit to open after consecutive failures")
	}

	time.Sleep(60 * time.Millisecond)
	if !manager.Allowed(targetURL) {
		t.Fatal("expected half-open attempt after open duration")
	}
	manager.RecordSuccess(targetURL, "req-3")
	if got := manager.state(targetURL); got != StateRecovering {
		t.Fatalf("expected target to remain recovering after the first success, got %s", got)
	}
	manager.RecordSuccess(targetURL, "req-4")
	if got := manager.state(targetURL); got != StateHealthy {
		t.Fatalf("expected healthy after recovery successes, got %s", got)
	}
}

func TestRecoveringTargetRemainsIneligibleUntilRecoveryCompletes(t *testing.T) {
	manager := New(Options{RecoverySuccesses: 2}, slog.New(slog.NewTextHandler(io.Discard, nil)))
	const targetURL = "http://recovering.local"
	manager.SyncTargets([]TargetRecord{{
		URL:   targetURL,
		State: StateRecovering,
	}})

	if got := manager.state(targetURL); got != StateRecovering {
		t.Fatalf("expected recovering state to be preserved, got %s", got)
	}
	if manager.Allowed(targetURL) {
		t.Fatal("recovering target must not receive traffic before it is healthy")
	}

	manager.RecordSuccess(targetURL, "")
	if manager.Allowed(targetURL) {
		t.Fatal("target must remain ineligible before required recovery checks complete")
	}
	manager.RecordSuccess(targetURL, "")
	if got := manager.state(targetURL); got != StateHealthy {
		t.Fatalf("expected target to become healthy after recovery checks, got %s", got)
	}
	if !manager.Allowed(targetURL) {
		t.Fatal("expected healthy target to receive traffic")
	}
}

func TestRecoveringCircuitDoesNotAdmitHalfOpenRequests(t *testing.T) {
	manager := New(Options{
		FailureThreshold:  1,
		OpenDuration:      5 * time.Millisecond,
		RecoverySuccesses: 2,
	}, slog.New(slog.NewTextHandler(io.Discard, nil)))
	const targetURL = "http://half-open-recovering.local"
	manager.SyncTargets([]TargetRecord{{URL: targetURL, State: StateHealthy}})
	manager.RecordFailure(targetURL, "", "unavailable")

	time.Sleep(10 * time.Millisecond)
	manager.RecordSuccess(targetURL, "")
	if manager.Allowed(targetURL) {
		t.Fatal("half-open request must remain blocked while health is recovering")
	}

	manager.RecordSuccess(targetURL, "")
	if !manager.Allowed(targetURL) {
		t.Fatal("expected target to accept traffic after recovery is complete")
	}
}

func (m *Manager) state(url string) UpstreamState {
	m.mu.RLock()
	defer m.mu.RUnlock()
	if record, ok := m.targets[url]; ok {
		return record.State
	}
	return StateUnknown
}
