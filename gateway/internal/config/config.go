package config

import (
	"errors"
	"fmt"
	"os"
	"strconv"
	"strings"
	"time"
)

// Config holds runtime configuration for the GoGate gateway process.
type Config struct {
	Environment              string
	Port                     int
	ReadTimeout              time.Duration
	WriteTimeout             time.Duration
	IdleTimeout              time.Duration
	ShutdownTimeout          time.Duration
	ProxyTimeout             time.Duration
	MaxBodyBytes             int64
	LogLevel                 string
	ControlPlaneURL          string
	ControlPlaneToken        string
	MetricsToken             string
	SyncInterval             time.Duration
	RoutesFile               string
	AllowPrivateUpstreams    bool
	RedisAddr                string
	RedisPassword            string
	RedisDB                  int
	CircuitFailureThreshold  int
	CircuitOpenDuration      time.Duration
	CircuitHalfOpenAttempts  int
	CircuitRecoverySuccesses int
	HealthCheckInterval      time.Duration
	HealthCheckTimeout       time.Duration
	RetryNonIdempotent       bool
	FailOnUpstream5xx        bool
}

// Load reads gateway configuration from environment variables and applies defaults.
func Load() (Config, error) {
	cfg := Config{
		Environment:              getEnv("APP_ENV", "local"),
		Port:                     8080,
		ReadTimeout:              15 * time.Second,
		WriteTimeout:             30 * time.Second,
		IdleTimeout:              60 * time.Second,
		ShutdownTimeout:          15 * time.Second,
		ProxyTimeout:             10 * time.Second,
		MaxBodyBytes:             10 << 20, // 10 MiB
		LogLevel:                 getEnv("GATEWAY_LOG_LEVEL", "info"),
		ControlPlaneURL:          strings.TrimRight(getEnv("GATEWAY_CONTROL_PLANE_URL", "http://admin:8000"), "/"),
		ControlPlaneToken:        os.Getenv("GATEWAY_INTERNAL_TOKEN"),
		MetricsToken:             strings.TrimSpace(os.Getenv("GATEWAY_METRICS_TOKEN")),
		SyncInterval:             30 * time.Second,
		RoutesFile:               getEnv("GATEWAY_ROUTES_FILE", ""),
		AllowPrivateUpstreams:    false,
		RedisAddr:                getEnv("GATEWAY_REDIS_ADDR", "redis:6379"),
		RedisPassword:            os.Getenv("REDIS_PASSWORD"),
		RedisDB:                  0,
		CircuitFailureThreshold:  3,
		CircuitOpenDuration:      30 * time.Second,
		CircuitHalfOpenAttempts:  1,
		CircuitRecoverySuccesses: 2,
		HealthCheckInterval:      15 * time.Second,
		HealthCheckTimeout:       2 * time.Second,
		RetryNonIdempotent:       false,
		FailOnUpstream5xx:        true,
	}

	var err error
	if cfg.Port, err = getEnvInt("GATEWAY_PORT", cfg.Port); err != nil {
		return Config{}, fmt.Errorf("invalid GATEWAY_PORT: %w", err)
	}
	if cfg.RedisDB, err = getEnvInt("GATEWAY_REDIS_DB", cfg.RedisDB); err != nil {
		return Config{}, fmt.Errorf("invalid GATEWAY_REDIS_DB: %w", err)
	}
	if cfg.MaxBodyBytes, err = getEnvInt64("GATEWAY_MAX_BODY_BYTES", cfg.MaxBodyBytes); err != nil {
		return Config{}, fmt.Errorf("invalid GATEWAY_MAX_BODY_BYTES: %w", err)
	}
	if cfg.AllowPrivateUpstreams, err = getEnvBool("GATEWAY_ALLOW_PRIVATE_UPSTREAMS", cfg.AllowPrivateUpstreams); err != nil {
		return Config{}, fmt.Errorf("invalid GATEWAY_ALLOW_PRIVATE_UPSTREAMS: %w", err)
	}
	if cfg.ReadTimeout, err = getEnvDuration("GATEWAY_READ_TIMEOUT", cfg.ReadTimeout); err != nil {
		return Config{}, fmt.Errorf("invalid GATEWAY_READ_TIMEOUT: %w", err)
	}
	if cfg.WriteTimeout, err = getEnvDuration("GATEWAY_WRITE_TIMEOUT", cfg.WriteTimeout); err != nil {
		return Config{}, fmt.Errorf("invalid GATEWAY_WRITE_TIMEOUT: %w", err)
	}
	if cfg.IdleTimeout, err = getEnvDuration("GATEWAY_IDLE_TIMEOUT", cfg.IdleTimeout); err != nil {
		return Config{}, fmt.Errorf("invalid GATEWAY_IDLE_TIMEOUT: %w", err)
	}
	if cfg.ShutdownTimeout, err = getEnvDuration("GATEWAY_SHUTDOWN_TIMEOUT", cfg.ShutdownTimeout); err != nil {
		return Config{}, fmt.Errorf("invalid GATEWAY_SHUTDOWN_TIMEOUT: %w", err)
	}
	if cfg.ProxyTimeout, err = getEnvDuration("GATEWAY_PROXY_TIMEOUT", cfg.ProxyTimeout); err != nil {
		return Config{}, fmt.Errorf("invalid GATEWAY_PROXY_TIMEOUT: %w", err)
	}
	if cfg.SyncInterval, err = getEnvDuration("GATEWAY_SYNC_INTERVAL", cfg.SyncInterval); err != nil {
		return Config{}, fmt.Errorf("invalid GATEWAY_SYNC_INTERVAL: %w", err)
	}
	if cfg.CircuitFailureThreshold, err = getEnvInt("GATEWAY_CIRCUIT_FAILURE_THRESHOLD", cfg.CircuitFailureThreshold); err != nil {
		return Config{}, fmt.Errorf("invalid GATEWAY_CIRCUIT_FAILURE_THRESHOLD: %w", err)
	}
	if cfg.CircuitOpenDuration, err = getEnvDuration("GATEWAY_CIRCUIT_OPEN_DURATION", cfg.CircuitOpenDuration); err != nil {
		return Config{}, fmt.Errorf("invalid GATEWAY_CIRCUIT_OPEN_DURATION: %w", err)
	}
	if cfg.CircuitHalfOpenAttempts, err = getEnvInt("GATEWAY_CIRCUIT_HALF_OPEN_ATTEMPTS", cfg.CircuitHalfOpenAttempts); err != nil {
		return Config{}, fmt.Errorf("invalid GATEWAY_CIRCUIT_HALF_OPEN_ATTEMPTS: %w", err)
	}
	if cfg.CircuitRecoverySuccesses, err = getEnvInt("GATEWAY_CIRCUIT_RECOVERY_SUCCESSES", cfg.CircuitRecoverySuccesses); err != nil {
		return Config{}, fmt.Errorf("invalid GATEWAY_CIRCUIT_RECOVERY_SUCCESSES: %w", err)
	}
	if cfg.HealthCheckInterval, err = getEnvDuration("GATEWAY_HEALTH_CHECK_INTERVAL", cfg.HealthCheckInterval); err != nil {
		return Config{}, fmt.Errorf("invalid GATEWAY_HEALTH_CHECK_INTERVAL: %w", err)
	}
	if cfg.HealthCheckTimeout, err = getEnvDuration("GATEWAY_HEALTH_CHECK_TIMEOUT", cfg.HealthCheckTimeout); err != nil {
		return Config{}, fmt.Errorf("invalid GATEWAY_HEALTH_CHECK_TIMEOUT: %w", err)
	}
	if cfg.RetryNonIdempotent, err = getEnvBool("GATEWAY_RETRY_NON_IDEMPOTENT", cfg.RetryNonIdempotent); err != nil {
		return Config{}, fmt.Errorf("invalid GATEWAY_RETRY_NON_IDEMPOTENT: %w", err)
	}
	if cfg.FailOnUpstream5xx, err = getEnvBool("GATEWAY_FAIL_ON_UPSTREAM_5XX", cfg.FailOnUpstream5xx); err != nil {
		return Config{}, fmt.Errorf("invalid GATEWAY_FAIL_ON_UPSTREAM_5XX: %w", err)
	}

	if err := cfg.Validate(); err != nil {
		return Config{}, err
	}

	return cfg, nil
}

// Validate checks that configuration bounds are valid before starting the server.
func (c Config) Validate() error {
	if c.Port < 1 || c.Port > 65535 {
		return errors.New("port must be between 1 and 65535")
	}
	if c.ReadTimeout <= 0 || c.WriteTimeout <= 0 || c.IdleTimeout <= 0 || c.ShutdownTimeout <= 0 || c.ProxyTimeout <= 0 {
		return errors.New("server and proxy timeouts must be positive durations")
	}
	if c.MaxBodyBytes <= 0 {
		return errors.New("max body bytes must be positive")
	}
	if c.SyncInterval <= 0 {
		return errors.New("sync interval must be a positive duration")
	}
	if c.RedisDB < 0 {
		return errors.New("redis db must be non-negative")
	}
	if c.CircuitFailureThreshold <= 0 || c.CircuitHalfOpenAttempts <= 0 || c.CircuitRecoverySuccesses <= 0 {
		return errors.New("circuit breaker thresholds must be positive")
	}
	if c.CircuitOpenDuration <= 0 || c.HealthCheckInterval <= 0 || c.HealthCheckTimeout <= 0 {
		return errors.New("circuit and health check durations must be positive")
	}
	return nil
}

// Address returns the TCP listen address in ":port" format.
func (c Config) Address() string {
	return fmt.Sprintf(":%d", c.Port)
}

func getEnv(key, fallback string) string {
	if val, ok := os.LookupEnv(key); ok && strings.TrimSpace(val) != "" {
		return strings.TrimSpace(val)
	}
	return fallback
}

func getEnvInt(key string, fallback int) (int, error) {
	val, ok := os.LookupEnv(key)
	if !ok || strings.TrimSpace(val) == "" {
		return fallback, nil
	}
	parsed, err := strconv.Atoi(strings.TrimSpace(val))
	if err != nil {
		return 0, err
	}
	return parsed, nil
}

func getEnvInt64(key string, fallback int64) (int64, error) {
	val, ok := os.LookupEnv(key)
	if !ok || strings.TrimSpace(val) == "" {
		return fallback, nil
	}
	parsed, err := strconv.ParseInt(strings.TrimSpace(val), 10, 64)
	if err != nil {
		return 0, err
	}
	return parsed, nil
}

func getEnvBool(key string, fallback bool) (bool, error) {
	val, ok := os.LookupEnv(key)
	if !ok || strings.TrimSpace(val) == "" {
		return fallback, nil
	}
	parsed, err := strconv.ParseBool(strings.TrimSpace(val))
	if err != nil {
		return false, err
	}
	return parsed, nil
}

func getEnvDuration(key string, fallback time.Duration) (time.Duration, error) {
	val, ok := os.LookupEnv(key)
	if !ok || strings.TrimSpace(val) == "" {
		return fallback, nil
	}
	parsed, err := time.ParseDuration(strings.TrimSpace(val))
	if err != nil {
		return 0, err
	}
	return parsed, nil
}
