package main

import (
	"encoding/json"
	"flag"
	"fmt"
	"io"
	"log/slog"
	"net/http"
	"os"
	"time"
)

func main() {
	port := flag.Int("port", 9001, "HTTP port for the mock upstream service")
	serviceName := flag.String("name", "mock-upstream", "Service name reported in responses")
	flag.Parse()

	logger := slog.New(slog.NewJSONHandler(os.Stdout, nil))

	mux := http.NewServeMux()
	mux.HandleFunc("/health", func(w http.ResponseWriter, r *http.Request) {
		writeJSON(w, http.StatusOK, map[string]string{
			"status":  "ok",
			"service": *serviceName,
		})
	})

	mux.HandleFunc("/slow", func(w http.ResponseWriter, r *http.Request) {
		delay := 2 * time.Second
		if raw := r.URL.Query().Get("delay"); raw != "" {
			if parsed, err := time.ParseDuration(raw); err == nil && parsed > 0 && parsed <= 30*time.Second {
				delay = parsed
			}
		}

		select {
		case <-time.After(delay):
			writeJSON(w, http.StatusOK, map[string]any{
				"service":  *serviceName,
				"delayed":  delay.String(),
				"path":     r.URL.Path,
				"received": time.Now().UTC().Format(time.RFC3339),
			})
		case <-r.Context().Done():
			return
		}
	})

	mux.HandleFunc("/", func(w http.ResponseWriter, r *http.Request) {
		body, _ := io.ReadAll(io.LimitReader(r.Body, 1<<20))
		writeJSON(w, http.StatusOK, map[string]any{
			"service":      *serviceName,
			"method":       r.Method,
			"path":         r.URL.Path,
			"query":        r.URL.RawQuery,
			"body":         string(body),
			"request_id":   r.Header.Get("X-Request-ID"),
			"forwarded_by": r.Header.Get("X-GoGate-Route"),
			"forwarded_ip": r.Header.Get("X-Forwarded-For"),
		})
	})

	addr := fmt.Sprintf(":%d", *port)
	logger.Info("starting mock upstream service", "service", *serviceName, "addr", addr)
	if err := http.ListenAndServe(addr, mux); err != nil {
		logger.Error("mock upstream exited", "error", err)
		os.Exit(1)
	}
}

func writeJSON(w http.ResponseWriter, statusCode int, payload any) {
	w.Header().Set("Content-Type", "application/json")
	w.WriteHeader(statusCode)
	_ = json.NewEncoder(w).Encode(payload)
}
