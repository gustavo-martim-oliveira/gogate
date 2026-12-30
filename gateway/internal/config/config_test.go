package config

import (
	"testing"
	"time"
)

func TestLoadDefaults(t *testing.T) {
	t.Setenv("GATEWAY_PORT", "")
	t.Setenv("GATEWAY_READ_TIMEOUT", "")
	t.Setenv("GATEWAY_PROXY_TIMEOUT", "")
	t.Setenv("GATEWAY_MAX_BODY_BYTES", "")

	cfg, err := Load()
	if err != nil {
		t.Fatalf("expected no error loading default config, got: %v", err)
	}

	if cfg.Port != 8080 {
		t.Fatalf("expected default port 8080, got %d", cfg.Port)
	}
	if cfg.ReadTimeout != 15*time.Second {
		t.Fatalf("expected default read timeout 15s, got %s", cfg.ReadTimeout)
	}
	if cfg.ProxyTimeout != 10*time.Second {
		t.Fatalf("expected default proxy timeout 10s, got %s", cfg.ProxyTimeout)
	}
	if cfg.MaxBodyBytes != 10<<20 {
		t.Fatalf("expected default max body 10MiB, got %d", cfg.MaxBodyBytes)
	}
	if cfg.SyncInterval != 30*time.Second {
		t.Fatalf("expected default sync interval 30s, got %s", cfg.SyncInterval)
	}
	if cfg.AllowPrivateUpstreams {
		t.Fatal("expected AllowPrivateUpstreams to default to false")
	}
}

func TestLoadCustomValuesAndValidation(t *testing.T) {
	t.Setenv("GATEWAY_PORT", "9090")
	t.Setenv("GATEWAY_SYNC_INTERVAL", "10s")
	t.Setenv("GATEWAY_PROXY_TIMEOUT", "4s")
	t.Setenv("GATEWAY_MAX_BODY_BYTES", "2048")
	t.Setenv("GATEWAY_ALLOW_PRIVATE_UPSTREAMS", "true")

	cfg, err := Load()
	if err != nil {
		t.Fatalf("expected no error, got: %v", err)
	}
	if cfg.Address() != ":9090" {
		t.Fatalf("expected address :9090, got %s", cfg.Address())
	}
	if cfg.ProxyTimeout != 4*time.Second {
		t.Fatalf("expected proxy timeout 4s, got %s", cfg.ProxyTimeout)
	}
	if cfg.MaxBodyBytes != 2048 {
		t.Fatalf("expected max body 2048, got %d", cfg.MaxBodyBytes)
	}
	if !cfg.AllowPrivateUpstreams {
		t.Fatal("expected AllowPrivateUpstreams to be true")
	}

	t.Setenv("GATEWAY_PORT", "70000")
	if _, err := Load(); err == nil {
		t.Fatal("expected validation error for out-of-range port")
	}

	t.Setenv("GATEWAY_PORT", "8080")
	t.Setenv("GATEWAY_MAX_BODY_BYTES", "-10")
	if _, err := Load(); err == nil {
		t.Fatal("expected validation error for non-positive max body bytes")
	}

	t.Setenv("GATEWAY_MAX_BODY_BYTES", "1024")
	t.Setenv("GATEWAY_ALLOW_PRIVATE_UPSTREAMS", "invalid")
	if _, err := Load(); err == nil {
		t.Fatal("expected parse error for invalid bool")
	}
}
