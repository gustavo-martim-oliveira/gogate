<?php

namespace App\Livewire\Concerns;

use App\Services\AuditLogger;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

trait AuthorizesAdminActions
{
    protected function authorizeAdmin(): void
    {
        Gate::authorize('access-admin');
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    protected function audit(string $action, string $resourceType, int|string|null $resourceId = null, array $metadata = []): void
    {
        app(AuditLogger::class)->record(
            Auth::user(),
            $action,
            $resourceType,
            $resourceId,
            $metadata
        );
    }
}
