<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Jobs\SendSlackNotificationJob;
use App\Services\IncidentRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GatewayEventsController extends Controller
{
    public function store(Request $request, IncidentRecorder $recorder): JsonResponse
    {
        $validated = $request->validate([
            'event_id' => ['nullable', 'string', 'max:100'],
            'type' => ['required', 'string', 'max:80'],
            'severity' => ['nullable', 'string', 'in:info,warning,critical'],
            'request_id' => ['nullable', 'string', 'max:64'],
            'service_name' => ['nullable', 'string', 'max:120'],
            'route_name' => ['nullable', 'string', 'max:120'],
            'route_path' => ['nullable', 'string', 'max:255'],
            'upstream_id' => ['nullable'],
            'upstream_name' => ['nullable', 'string', 'max:120'],
            'target_id' => ['nullable'],
            'target_url' => ['nullable', 'string', 'max:500'],
            'attempts' => ['nullable', 'integer', 'min:0'],
            'error' => ['nullable', 'string', 'max:5000'],
            'occurred_at' => ['nullable', 'string', 'max:64'],
            'metadata' => ['nullable', 'array'],
        ]);

        $incident = $recorder->record($validated);

        $eventPayload = $validated;
        if ($incident) {
            $eventPayload['incident_id'] = $incident->id;
        }
        $eventPayload['severity'] = $eventPayload['severity'] ?? ($incident?->severity ?? 'warning');

        SendSlackNotificationJob::dispatch($eventPayload);

        return response()->json([
            'status' => 'accepted',
            'incident_id' => $incident?->id,
        ], 202);
    }
}
