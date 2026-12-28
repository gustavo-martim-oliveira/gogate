<?php

namespace App\Services;

use App\Events\GatewayOperationEvent;
use App\Models\AuditLog;
use App\Models\User;

class AuditLogger
{
    private const SENSITIVE_KEYS = [
        'key',
        'api_key',
        'plain_key',
        'key_hash',
        'token',
        'secret',
        'password',
        'authorization',
    ];

    /**
     * Persist an immutable administrative audit trail entry with sensitive fields redacted.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function record(
        ?User $user,
        string $action,
        string $resourceType,
        int|string|null $resourceId = null,
        array $metadata = []
    ): AuditLog {
        $cleanMetadata = $this->redact($metadata);
        $audit = AuditLog::create([
            'user_id' => $user?->id,
            'action' => $action,
            'resource_type' => $resourceType,
            'resource_id' => $resourceId !== null ? (string) $resourceId : null,
            'metadata' => $cleanMetadata,
            'created_at' => now(),
        ]);

        event(new GatewayOperationEvent(
            $action,
            $resourceType,
            $resourceId,
            $cleanMetadata,
        ));

        return $audit;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function redact(array $data): array
    {
        $clean = [];
        foreach ($data as $key => $value) {
            if (in_array(strtolower((string) $key), self::SENSITIVE_KEYS, true)) {
                $clean[$key] = '[REDACTED]';

                continue;
            }
            $clean[$key] = is_array($value) ? $this->redact($value) : $value;
        }

        return $clean;
    }
}
