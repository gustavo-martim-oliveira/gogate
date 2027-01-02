<?php

namespace App\Services;

use App\Models\ApiClientPolicy;
use App\Models\ApiKey;
use App\Models\GatewayRoute;
use App\Models\IntegrationSetting;
use App\Models\RateLimitPolicy;
use App\Models\Upstream;

class GatewayConfigBuilder
{
    /**
     * Build a deterministic configuration snapshot consumed by GoGate gateway nodes.
     *
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $upstreams = Upstream::query()
            ->where('is_active', true)
            ->with(['targets' => fn ($query) => $query->where('is_active', true)->orderBy('priority')->orderBy('id')])
            ->orderBy('id')
            ->get()
            ->map(fn (Upstream $upstream): array => [
                'id' => $upstream->id,
                'name' => $upstream->name,
                'algorithm' => $upstream->algorithm->value,
                'failback_strategy' => $upstream->failback_strategy?->value ?? 'gradual',
                'is_active' => $upstream->is_active,
                'require_api_key' => $upstream->require_api_key,
                'targets' => $upstream->targets->map(fn ($target): array => [
                    'id' => $target->id,
                    'url' => $target->url,
                    'weight' => $target->weight,
                    'is_healthy' => $target->is_healthy,
                    'is_active' => $target->is_active,
                    'priority' => $target->priority,
                    'health_state' => $target->health_state,
                    'manual_reintegrated_at' => $target->manual_reintegrated_at?->toIso8601String(),
                    'rate_limit_enabled' => $target->rate_limit_enabled,
                    'rate_limit_max_requests' => $target->rate_limit_max_requests,
                    'rate_limit_window_seconds' => $target->rate_limit_window_seconds,
                ])->values()->all(),
            ])
            ->values()
            ->all();

        $routes = GatewayRoute::query()
            ->where('is_active', true)
            ->whereHas('upstream', fn ($query) => $query->where('is_active', true))
            ->orderBy('id')
            ->get()
            ->map(fn (GatewayRoute $route): array => [
                'id' => $route->id,
                'name' => $route->name,
                'path' => $route->path,
                'methods' => array_values($route->methods ?? []),
                'upstream_id' => $route->upstream_id,
                'rate_limit_policy_id' => $route->rate_limit_policy_id,
                'strip_prefix' => $route->strip_prefix,
                'is_active' => $route->is_active,
                'require_api_key' => $route->require_api_key,
            ])
            ->values()
            ->all();

        $rateLimitPolicies = RateLimitPolicy::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get()
            ->map(fn (RateLimitPolicy $policy): array => [
                'id' => $policy->id,
                'name' => $policy->name,
                'max_requests' => $policy->max_requests,
                'window_seconds' => $policy->window_seconds,
                'is_active' => $policy->is_active,
            ])
            ->values()
            ->all();

        $apiKeys = ApiKey::query()
            ->where('is_active', true)
            ->whereHas('client', fn ($query) => $query->where('is_active', true))
            ->with('client:id,name,is_active')
            ->orderBy('id')
            ->get()
            ->map(fn (ApiKey $apiKey): array => [
                'id' => $apiKey->id,
                'api_client_id' => $apiKey->api_client_id,
                'client_name' => $apiKey->client?->name ?? '',
                'client_is_active' => (bool) $apiKey->client?->is_active,
                'key_hash' => $apiKey->key_hash,
                'is_active' => $apiKey->is_active,
                'expires_at' => $apiKey->expires_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        $clientPolicies = ApiClientPolicy::query()
            ->where('is_active', true)
            ->whereHas('client', fn ($query) => $query->where('is_active', true))
            ->orderBy('api_client_id')
            ->get()
            ->map(fn (ApiClientPolicy $policy): array => [
                'api_client_id' => $policy->api_client_id,
                'is_active' => $policy->is_active,
                'allowed_upstream_ids' => $policy->allowed_upstream_ids,
                'allowed_route_ids' => $policy->allowed_route_ids,
                'allowed_methods' => $policy->allowed_methods,
                'allowed_paths' => $policy->allowed_paths,
            ])
            ->values()
            ->all();

        $trustedProxiesSetting = IntegrationSetting::query()->where('key', 'trusted_proxies')->first();
        $trustedProxies = $trustedProxiesSetting && $trustedProxiesSetting->enabled
            ? array_values(array_filter((array) ($trustedProxiesSetting->config['cidrs'] ?? [])))
            : [];

        $core = [
            'routes' => $routes,
            'upstreams' => $upstreams,
            'rate_limit_policies' => $rateLimitPolicies,
            'api_keys' => $apiKeys,
            'client_policies' => $clientPolicies,
            'trusted_proxies' => $trustedProxies,
        ];

        $version = hash('sha256', (string) json_encode($core, JSON_THROW_ON_ERROR));

        return [
            'version' => $version,
            'generated_at' => now()->toIso8601String(),
            'sync_interval_seconds' => (int) config('services.gateway.sync_interval_seconds', 30),
            ...$core,
        ];
    }
}
