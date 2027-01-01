package observability

import (
	"bytes"
	"context"
	"crypto/rand"
	"encoding/hex"
	"encoding/json"
	"log/slog"
	"net/http"
	"strings"
	"time"
)

// OperationalEvent represents a structured error/availability event sent from Go Gateway to Laravel Control Plane.
type OperationalEvent struct {
	EventID      string         `json:"event_id"`
	Type         string         `json:"type"`
	Severity     string         `json:"severity"`
	RequestID    string         `json:"request_id,omitempty"`
	ServiceName  string         `json:"service_name,omitempty"`
	RouteName    string         `json:"route_name,omitempty"`
	RoutePath    string         `json:"route_path,omitempty"`
	UpstreamID   string         `json:"upstream_id,omitempty"`
	UpstreamName string         `json:"upstream_name,omitempty"`
	TargetID     string         `json:"target_id,omitempty"`
	TargetURL    string         `json:"target_url,omitempty"`
	Attempts     int            `json:"attempts,omitempty"`
	Error        string         `json:"error,omitempty"`
	OccurredAt   string         `json:"occurred_at"`
	Metadata     map[string]any `json:"metadata,omitempty"`
}

// EventSender asynchronously posts operational events to the Laravel Control Plane internal endpoint.
// The gateway never communicates directly with Slack and never blocks proxy traffic on delivery.
type EventSender struct {
	endpoint string
	token    string
	client   *http.Client
	logger   *slog.Logger
	ch       chan OperationalEvent
}

// NewEventSender creates a bounded async event sender. Returns nil if endpoint or token is empty.
func NewEventSender(controlPlaneURL, token string, logger *slog.Logger) *EventSender {
	endpoint := strings.TrimRight(strings.TrimSpace(controlPlaneURL), "/")
	token = strings.TrimSpace(token)
	if endpoint == "" || token == "" {
		return nil
	}

	s := &EventSender{
		endpoint: endpoint + "/api/internal/gateway/events",
		token:    token,
		client:   &http.Client{Timeout: 4 * time.Second},
		logger:   logger,
		ch:       make(chan OperationalEvent, 256),
	}

	go s.run()

	return s
}

// Emit enqueues an event without blocking the caller. Drops events safely when the buffer is full.
func (s *EventSender) Emit(ev OperationalEvent) {
	if s == nil {
		return
	}
	if ev.EventID == "" {
		ev.EventID = newEventID()
	}
	if ev.OccurredAt == "" {
		ev.OccurredAt = time.Now().UTC().Format(time.RFC3339)
	}
	if ev.Severity == "" {
		ev.Severity = "warning"
	}

	select {
	case s.ch <- ev:
	default:
		if s.logger != nil {
			s.logger.Warn("operational event buffer full; dropping event", "type", ev.Type)
		}
	}
}

func (s *EventSender) run() {
	for ev := range s.ch {
		ctx, cancel := context.WithTimeout(context.Background(), 4*time.Second)
		s.send(ctx, ev)
		cancel()
	}
}

func (s *EventSender) send(ctx context.Context, ev OperationalEvent) {
	payload, err := json.Marshal(ev)
	if err != nil {
		return
	}

	req, err := http.NewRequestWithContext(ctx, http.MethodPost, s.endpoint, bytes.NewReader(payload))
	if err != nil {
		return
	}
	req.Header.Set("Content-Type", "application/json")
	req.Header.Set("X-GoGate-Token", s.token)

	resp, err := s.client.Do(req)
	if err != nil {
		if s.logger != nil {
			s.logger.Warn("failed to forward operational event to control plane", "type", ev.Type, "error", err)
		}
		return
	}
	defer resp.Body.Close()

	if resp.StatusCode >= 300 && s.logger != nil {
		s.logger.Warn("control plane rejected operational event", "type", ev.Type, "status", resp.StatusCode)
	}
}

func newEventID() string {
	buf := make([]byte, 12)
	if _, err := rand.Read(buf); err != nil {
		return "ev-fallback"
	}
	return "ev_" + hex.EncodeToString(buf)
}
