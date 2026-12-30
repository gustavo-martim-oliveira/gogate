package ratelimit

import (
	"context"
	"encoding/json"
	"fmt"
	"time"

	"github.com/redis/go-redis/v9"
)

type Limiter struct {
	client *redis.Client
}

type Result struct {
	Allowed    bool
	Remaining  int64
	RetryAfter time.Duration
}

func New(addr, password string, db int) *Limiter {
	return &Limiter{
		client: redis.NewClient(&redis.Options{
			Addr:     addr,
			Password: password,
			DB:       db,
		}),
	}
}

func (l *Limiter) Allow(ctx context.Context, key string, maxRequests int, window time.Duration) (Result, error) {
	script := redis.NewScript(`
		local current = redis.call("INCR", KEYS[1])
		if current == 1 then
			redis.call("PEXPIRE", KEYS[1], ARGV[1])
		end
		local ttl = redis.call("PTTL", KEYS[1])
		return {current, ttl}
	`)

	values, err := script.Run(ctx, l.client, []string{key}, window.Milliseconds()).Int64Slice()
	if err != nil {
		return Result{}, fmt.Errorf("execute rate limit script: %w", err)
	}
	if len(values) != 2 {
		return Result{}, fmt.Errorf("unexpected rate limit response")
	}

	current := values[0]
	ttlMillis := values[1]
	if ttlMillis < 0 {
		ttlMillis = window.Milliseconds()
	}
	return Result{
		Allowed:    current <= int64(maxRequests),
		Remaining:  max(int64(maxRequests)-current, 0),
		RetryAfter: time.Duration(ttlMillis) * time.Millisecond,
	}, nil
}

func (l *Limiter) Close() error {
	return l.client.Close()
}

func (l *Limiter) RecordRequest(ctx context.Context, payload any) error {
	data, err := json.Marshal(payload)
	if err != nil {
		return fmt.Errorf("encode gateway request log: %w", err)
	}
	pipe := l.client.TxPipeline()
	pipe.RPush(ctx, "gogate:gateway-request-logs", data)
	pipe.LTrim(ctx, "gogate:gateway-request-logs", -10000, -1)
	_, err = pipe.Exec(ctx)
	if err != nil {
		return fmt.Errorf("record gateway request log: %w", err)
	}
	return nil
}
