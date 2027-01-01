<?php

namespace App\Services;

use App\Models\IntegrationSetting;
use App\Models\NotificationDelivery;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;
use Throwable;

class SlackNotifier
{
    public const SEVERITY_ORDER = [
        'info' => 1,
        'warning' => 2,
        'critical' => 3,
    ];

    public const DEFAULT_CATEGORIES = [
        'gateway_internal_error',
        'upstream_unavailable',
        'no_healthy_destination',
        'failover_executed',
        'circuit_breaker_open',
        'application_error',
    ];

    public function settings(): IntegrationSetting
    {
        return IntegrationSetting::query()->firstOrCreate(
            ['key' => 'slack'],
            [
                'enabled' => false,
                'config' => [
                    'min_severity' => 'warning',
                    'categories' => self::DEFAULT_CATEGORIES,
                    'throttle_seconds' => 60,
                ],
            ]
        );
    }

    public function meetsSeverity(string $severity, string $minSeverity): bool
    {
        $actual = self::SEVERITY_ORDER[strtolower($severity)] ?? 2;
        $minimum = self::SEVERITY_ORDER[strtolower($minSeverity)] ?? 2;

        return $actual >= $minimum;
    }

    /**
     * @param  array<string, mixed>  $event
     */
    public function sendEvent(array $event): NotificationDelivery
    {
        $settings = $this->settings();
        $eventId = isset($event['event_id']) && trim((string) $event['event_id']) !== ''
            ? substr(trim((string) $event['event_id']), 0, 100)
            : null;
        $eventType = substr((string) ($event['type'] ?? 'application_error'), 0, 80);
        $severity = strtolower((string) ($event['severity'] ?? 'warning'));
        $serviceName = isset($event['service_name']) ? substr((string) $event['service_name'], 0, 120) : null;
        $routePath = isset($event['route_path']) ? substr((string) $event['route_path'], 0, 255) : null;

        // Deduplicate by event_id when already sent.
        if ($eventId !== null) {
            $existing = NotificationDelivery::query()->where('event_id', $eventId)->first();
            if ($existing && $existing->status === 'sent') {
                return $existing;
            }
            $delivery = $existing ?? NotificationDelivery::query()->create([
                'channel' => 'slack',
                'event_id' => $eventId,
                'event_type' => $eventType,
                'severity' => $severity,
                'service_name' => $serviceName,
                'route_path' => $routePath,
                'status' => 'pending',
                'payload' => $this->sanitizedPayload($event),
            ]);
        } else {
            $delivery = NotificationDelivery::query()->create([
                'channel' => 'slack',
                'event_id' => null,
                'event_type' => $eventType,
                'severity' => $severity,
                'service_name' => $serviceName,
                'route_path' => $routePath,
                'status' => 'pending',
                'payload' => $this->sanitizedPayload($event),
            ]);
        }

        if (! $settings->enabled || ! $settings->hasSecret('webhook_url')) {
            $delivery->update([
                'status' => 'skipped_disabled',
                'error_message' => 'Slack integration is disabled or webhook URL is not configured.',
            ]);

            return $delivery;
        }

        $config = $settings->config ?? [];
        $minSeverity = (string) ($config['min_severity'] ?? 'warning');
        $categories = (array) ($config['categories'] ?? self::DEFAULT_CATEGORIES);

        if ($eventType !== 'slack_test' && ! in_array($eventType, $categories, true)) {
            $delivery->update([
                'status' => 'skipped_filtered',
                'error_message' => 'Event category is disabled in Slack settings.',
            ]);

            return $delivery;
        }

        if ($eventType !== 'slack_test' && ! $this->meetsSeverity($severity, $minSeverity)) {
            $delivery->update([
                'status' => 'skipped_filtered',
                'error_message' => 'Event severity is below the configured minimum.',
            ]);

            return $delivery;
        }

        // Flood protection: limit repeated alerts of the same type + service.
        $throttleSeconds = max(10, min(3600, (int) ($config['throttle_seconds'] ?? 60)));
        if ($eventType !== 'slack_test') {
            $throttleKey = 'gogate:slack:'.$eventType.':'.($serviceName ?: 'global');
            if (RateLimiter::tooManyAttempts($throttleKey, 1)) {
                $delivery->update([
                    'status' => 'skipped_throttled',
                    'error_message' => 'Notification suppressed by flood protection window.',
                ]);

                return $delivery;
            }
            RateLimiter::hit($throttleKey, $throttleSeconds);
        }

        $webhookUrl = (string) $settings->getSecretValue('webhook_url');
        if (! str_starts_with($webhookUrl, 'https://hooks.slack.com/')) {
            $delivery->update([
                'status' => 'failed',
                'attempts' => $delivery->attempts + 1,
                'error_message' => 'Configured webhook URL is not a valid Slack Incoming Webhook URL.',
            ]);
            $settings->update([
                'last_status' => 'error',
                'last_error' => 'Invalid Slack webhook URL domain.',
                'last_tested_at' => now(),
            ]);

            return $delivery;
        }

        $message = $this->formatSlackPayload($event, $eventType, $severity, $serviceName, $routePath);

        $delivery->increment('attempts');

        try {
            $response = Http::timeout(6)->post($webhookUrl, $message);
            if ($response->successful()) {
                $delivery->update([
                    'status' => 'sent',
                    'http_status' => $response->status(),
                    'error_message' => null,
                    'sent_at' => now(),
                ]);
                $settings->update([
                    'last_status' => 'ok',
                    'last_error' => null,
                    'last_tested_at' => now(),
                ]);

                return $delivery;
            }

            $errorMessage = 'Slack returned HTTP '.$response->status().'.';
            $delivery->update([
                'status' => 'failed',
                'http_status' => $response->status(),
                'error_message' => $errorMessage,
            ]);
            $settings->update([
                'last_status' => 'error',
                'last_error' => $errorMessage,
                'last_tested_at' => now(),
            ]);

            if ($response->status() === 429 || $response->serverError()) {
                throw new RuntimeException($errorMessage);
            }
        } catch (Throwable $exception) {
            $safeError = $this->redactWebhook($exception->getMessage(), $webhookUrl);
            $delivery->update([
                'status' => 'failed',
                'error_message' => $safeError,
            ]);
            $settings->update([
                'last_status' => 'error',
                'last_error' => $safeError,
                'last_tested_at' => now(),
            ]);

            throw new RuntimeException($safeError, previous: $exception);
        }

        return $delivery;
    }

    /**
     * @param  array<string, mixed>  $event
     * @return array<string, mixed>
     */
    private function formatSlackPayload(array $event, string $eventType, string $severity, ?string $serviceName, ?string $routePath): array
    {
        $emoji = match ($severity) {
            'critical' => ':rotating_light:',
            'warning' => ':warning:',
            default => ':information_source:',
        };
        $color = match ($severity) {
            'critical' => '#e11d48',
            'warning' => '#f59e0b',
            default => '#06b6d4',
        };

        $lines = [
            "*Event:* `{$eventType}`",
            "*Severity:* `".strtoupper($severity).'`',
        ];
        if ($serviceName) {
            $lines[] = "*Service:* `{$serviceName}`";
        }
        if ($routePath) {
            $lines[] = "*Route:* `{$routePath}`";
        }
        if (! empty($event['upstream_name'])) {
            $lines[] = '*Upstream:* `'.$event['upstream_name'].'`';
        }
        if (! empty($event['request_id'])) {
            $lines[] = '*Request ID:* `'.$event['request_id'].'`';
        }
        if (! empty($event['incident_id'])) {
            $lines[] = '*Incident:* #'.$event['incident_id'];
        }
        if (! empty($event['error'])) {
            $lines[] = '*Details:* '.substr((string) $event['error'], 0, 400);
        }
        $lines[] = '*Timestamp:* '.($event['occurred_at'] ?? now()->toIso8601String());

        return [
            'text' => "{$emoji} *GoGate Alert* — `{$eventType}` (`".strtoupper($severity).'` )',
            'attachments' => [
                [
                    'color' => $color,
                    'text' => implode("\n", $lines),
                    'footer' => 'GoGate Control Plane',
                ],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $event
     * @return array<string, mixed>
     */
    private function sanitizedPayload(array $event): array
    {
        unset(
            $event['webhook_url'],
            $event['authorization'],
            $event['api_key'],
            $event['token'],
            $event['password'],
            $event['secret']
        );

        return $event;
    }

    private function redactWebhook(string $message, string $webhookUrl): string
    {
        return str_replace($webhookUrl, '[REDACTED_WEBHOOK_URL]', $message);
    }
}
