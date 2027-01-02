package main

import (
	"context"
	"errors"
	"net/http"
	"os"
	"os/signal"
	"syscall"

	"github.com/gustavo-martim-oliveira/gogate/gateway/internal/config"
	"github.com/gustavo-martim-oliveira/gogate/gateway/internal/controlplane"
	"github.com/gustavo-martim-oliveira/gogate/gateway/internal/health"
	"github.com/gustavo-martim-oliveira/gogate/gateway/internal/observability"
	"github.com/gustavo-martim-oliveira/gogate/gateway/internal/proxy"
	"github.com/gustavo-martim-oliveira/gogate/gateway/internal/ratelimit"
	"github.com/gustavo-martim-oliveira/gogate/gateway/internal/router"
	"github.com/gustavo-martim-oliveira/gogate/gateway/internal/server"
)

func main() {
	cfg, err := config.Load()
	if err != nil {
		logger := observability.NewLogger("error", os.Stderr)
		logger.Error("failed to load gateway configuration", "error", err)
		os.Exit(1)
	}

	logger := observability.NewLogger(cfg.LogLevel, os.Stdout)
	rtr := router.New()

	if cfg.RoutesFile != "" {
		routes, err := router.LoadRoutesFromFile(cfg.RoutesFile)
		if err != nil {
			logger.Error("failed to load initial routes file", "path", cfg.RoutesFile, "error", err)
			os.Exit(1)
		}
		if err := rtr.UpdateRoutes(routes); err != nil {
			logger.Error("failed to compile initial routes", "path", cfg.RoutesFile, "error", err)
			os.Exit(1)
		}
		logger.Info("loaded routes from file", "path", cfg.RoutesFile, "active_routes", rtr.RouteCount())
	}

	syncCtx, cancelSync := context.WithCancel(context.Background())
	defer cancelSync()

	var syncer *controlplane.Syncer
	if cfg.ControlPlaneURL != "" && cfg.ControlPlaneToken != "" {
		syncer = controlplane.NewSyncer(
			cfg.ControlPlaneURL,
			cfg.ControlPlaneToken,
			cfg.SyncInterval,
			rtr,
			logger,
		)
		go syncer.Start(syncCtx)
	} else {
		logger.Warn("control plane synchronization disabled because GATEWAY_INTERNAL_TOKEN is not configured")
	}

	healthManager := health.New(health.Options{
		FailureThreshold:  cfg.CircuitFailureThreshold,
		OpenDuration:      cfg.CircuitOpenDuration,
		HalfOpenAttempts:  cfg.CircuitHalfOpenAttempts,
		RecoverySuccesses: cfg.CircuitRecoverySuccesses,
		CheckInterval:     cfg.HealthCheckInterval,
		CheckTimeout:      cfg.HealthCheckTimeout,
		RedisAddr:         cfg.RedisAddr,
		RedisPassword:     cfg.RedisPassword,
		RedisDB:           cfg.RedisDB,
	}, logger)
	defer healthManager.Close()
	go healthManager.Start(syncCtx, rtr)

	proxyHandler := proxy.New(proxy.Options{
		Timeout:               cfg.ProxyTimeout,
		AllowPrivateUpstreams: cfg.AllowPrivateUpstreams,
		Health:                healthManager,
		RetryNonIdempotent:    cfg.RetryNonIdempotent,
		FailOnUpstream5xx:     cfg.FailOnUpstream5xx,
	}, logger)

	srv := server.New(cfg, logger, rtr, proxyHandler)
	if syncer != nil {
		srv.SetControlPlane(syncer)
	}
	limiter := ratelimit.New(cfg.RedisAddr, cfg.RedisPassword, cfg.RedisDB)
	defer limiter.Close()
	srv.SetRateLimiter(limiter)

	errCh := make(chan error, 1)
	go func() {
		if err := srv.Start(); err != nil && !errors.Is(err, http.ErrServerClosed) {
			errCh <- err
		}
		close(errCh)
	}()

	sigCtx, stop := signal.NotifyContext(context.Background(), syscall.SIGINT, syscall.SIGTERM)
	defer stop()

	select {
	case err := <-errCh:
		if err != nil {
			logger.Error("gateway server exited unexpectedly", "error", err)
			os.Exit(1)
		}
	case <-sigCtx.Done():
		logger.Info("shutdown signal received")
	}

	cancelSync()

	shutdownCtx, cancel := context.WithTimeout(context.Background(), cfg.ShutdownTimeout)
	defer cancel()

	if err := srv.Shutdown(shutdownCtx); err != nil {
		logger.Error("graceful shutdown failed", "error", err)
		os.Exit(1)
	}

	logger.Info("gogate gateway stopped cleanly")
}
