<?php

namespace Tests\Feature;

use App\Jobs\SendSlackNotificationJob;
use App\Models\AuditLog;
use App\Models\DatabaseBackup;
use App\Models\DataExport;
use App\Models\GatewayRequestLog;
use App\Models\GatewayRoute;
use App\Models\IntegrationSetting;
use App\Models\NotificationDelivery;
use App\Models\Upstream;
use App\Models\User;
use App\Services\DatabaseBackupService;
use App\Services\DataExportService;
use App\Services\SlackNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ObservabilitySlackBackupExportTest extends TestCase
{
    use RefreshDatabase;

    private function seedPermissions(): void
    {
        foreach ([
            'dashboard.view', 'routes.view', 'routes.manage',
            'upstreams.view', 'incidents.view',
            'integrations.manage', 'slack.manage',
            'backups.create', 'backups.download', 'backups.delete',
            'exports.request_logs', 'exports.audit_logs', 'exports.routes',
        ] as $name) {
            Permission::findOrCreate($name, 'web');
        }
        Role::findOrCreate('Super Admin', 'web')->syncPermissions(Permission::all());
        Role::findOrCreate('Viewer', 'web')->syncPermissions(['dashboard.view', 'routes.view', 'upstreams.view', 'incidents.view']);
    }

    public function test_internal_gateway_events_endpoint_requires_token_and_queues_slack_job(): void
    {
        Queue::fake();
        config(['services.gateway.internal_token' => 'secret-internal-token']);

        $this->postJson('/api/internal/gateway/events', [
            'type' => 'gateway_internal_error',
            'severity' => 'critical',
        ])->assertUnauthorized();

        $this->withHeaders(['X-GoGate-Token' => 'secret-internal-token'])
            ->postJson('/api/internal/gateway/events', [
                'event_id' => 'ev_test_001',
                'type' => 'gateway_internal_error',
                'severity' => 'critical',
                'service_name' => 'gogate-gateway',
                'route_path' => '/api/orders',
                'error' => 'upstream connection refused',
            ])
            ->assertStatus(202)
            ->assertJson(['status' => 'accepted']);

        Queue::assertPushed(SendSlackNotificationJob::class);
    }

    public function test_slack_notifier_encrypts_secret_deduplicates_and_filters_severity(): void
    {
        Http::fake(['https://hooks.slack.com/*' => Http::response('ok', 200)]);

        $notifier = app(SlackNotifier::class);
        $settings = $notifier->settings();
        $webhook = 'https://hooks.slack.com/services/T000/B000/SECRET123';
        $settings->update([
            'enabled' => true,
            'config' => [
                'min_severity' => 'warning',
                'categories' => ['gateway_internal_error'],
                'throttle_seconds' => 60,
            ],
            'secret' => ['webhook_url' => $webhook],
        ]);

        // Secret must be hidden from serialization.
        $this->assertArrayNotHasKey('secret', $settings->fresh()->toArray());
        $this->assertSame($webhook, $settings->fresh()->getSecretValue('webhook_url'));

        // Filtered out by severity (info < warning).
        $filtered = $notifier->sendEvent([
            'event_id' => 'ev_low_sev',
            'type' => 'gateway_internal_error',
            'severity' => 'info',
            'service_name' => 'svc-a',
        ]);
        $this->assertSame('skipped_filtered', $filtered->status);

        // Delivered successfully.
        $sent = $notifier->sendEvent([
            'event_id' => 'ev_crit_1',
            'type' => 'gateway_internal_error',
            'severity' => 'critical',
            'service_name' => 'svc-a',
            'error' => 'boom',
        ]);
        $this->assertSame('sent', $sent->status);

        // Duplicate event_id does not send a second HTTP request.
        $dup = $notifier->sendEvent([
            'event_id' => 'ev_crit_1',
            'type' => 'gateway_internal_error',
            'severity' => 'critical',
            'service_name' => 'svc-a',
        ]);
        $this->assertSame($sent->id, $dup->id);
        Http::assertSentCount(1);
    }

    public function test_slack_notifier_throws_on_server_error_for_queue_retry(): void
    {
        Http::fake(['https://hooks.slack.com/*' => Http::response('server error', 500)]);

        $notifier = app(SlackNotifier::class);
        $notifier->settings()->update([
            'enabled' => true,
            'config' => [
                'min_severity' => 'warning',
                'categories' => ['gateway_internal_error'],
                'throttle_seconds' => 10,
            ],
            'secret' => ['webhook_url' => 'https://hooks.slack.com/services/T000/B000/RETRY'],
        ]);

        $this->expectException(RuntimeException::class);

        $notifier->sendEvent([
            'event_id' => 'ev_retry_1',
            'type' => 'gateway_internal_error',
            'severity' => 'critical',
            'service_name' => 'svc-retry',
        ]);

        $this->assertSame('failed', NotificationDelivery::query()->where('event_id', 'ev_retry_1')->value('status'));
    }

    public function test_pg_dump_command_covers_all_four_backup_combinations(): void
    {
        $service = app(DatabaseBackupService::class);
        $conn = ['host' => 'postgres', 'port' => 5432, 'username' => 'gogate', 'database' => 'gogate'];

        $full = $service->buildPgDumpCommand($conn, new DatabaseBackup(['include_request_logs' => true, 'include_audit_logs' => true]), '/tmp/full.sql');
        $this->assertNotContains('--exclude-table-data=public.gateway_request_logs', $full);
        $this->assertNotContains('--exclude-table-data=public.audit_logs', $full);

        $noReq = $service->buildPgDumpCommand($conn, new DatabaseBackup(['include_request_logs' => false, 'include_audit_logs' => true]), '/tmp/no-req.sql');
        $this->assertContains('--exclude-table-data=public.gateway_request_logs', $noReq);
        $this->assertNotContains('--exclude-table-data=public.audit_logs', $noReq);

        $noAudit = $service->buildPgDumpCommand($conn, new DatabaseBackup(['include_request_logs' => true, 'include_audit_logs' => false]), '/tmp/no-audit.sql');
        $this->assertNotContains('--exclude-table-data=public.gateway_request_logs', $noAudit);
        $this->assertContains('--exclude-table-data=public.audit_logs', $noAudit);

        $core = $service->buildPgDumpCommand($conn, new DatabaseBackup(['include_request_logs' => false, 'include_audit_logs' => false]), '/tmp/core.sql');
        $this->assertContains('--exclude-table-data=public.gateway_request_logs', $core);
        $this->assertContains('--exclude-table-data=public.audit_logs', $core);
    }

    public function test_filtered_data_exports_for_routes_audit_and_request_logs(): void
    {
        Storage::fake('local');
        $service = app(DataExportService::class);

        $upstream = Upstream::query()->create(['name' => 'orders-svc', 'algorithm' => 'round_robin', 'is_active' => true]);
        $route = GatewayRoute::query()->create([
            'name' => 'orders-api',
            'path' => '/api/orders/*',
            'methods' => ['GET', 'POST'],
            'upstream_id' => $upstream->id,
            'is_active' => true,
        ]);
        GatewayRoute::query()->create([
            'name' => 'legacy-api',
            'path' => '/api/legacy/*',
            'methods' => ['DELETE'],
            'upstream_id' => $upstream->id,
            'is_active' => false,
        ]);

        GatewayRequestLog::query()->create([
            'request_id' => 'req-ok-1',
            'route_id' => $route->id,
            'upstream_id' => $upstream->id,
            'method' => 'GET',
            'path' => '/api/orders/1',
            'response_status' => 200,
            'response_time_ms' => 15,
            'created_at' => now(),
        ]);
        GatewayRequestLog::query()->create([
            'request_id' => 'req-err-1',
            'route_id' => $route->id,
            'upstream_id' => $upstream->id,
            'method' => 'POST',
            'path' => '/api/orders',
            'response_status' => 502,
            'response_time_ms' => 120,
            'created_at' => now(),
        ]);

        AuditLog::query()->create([
            'action' => 'slack.settings_updated',
            'resource_type' => 'integration_setting',
            'metadata' => ['webhook_url' => 'https://hooks.slack.com/secret', 'enabled' => true],
            'created_at' => now(),
        ]);

        // Routes CSV filtered by isActive = 1
        $routeExport = DataExport::query()->create(['export_type' => 'routes', 'format' => 'csv', 'filters' => ['isActive' => '1'], 'status' => 'queued']);
        $routeExport = $service->run($routeExport);
        $this->assertSame('completed', $routeExport->status);
        $this->assertSame(1, $routeExport->row_count);
        $csv = Storage::disk('local')->get($routeExport->path);
        $this->assertStringContainsString('orders-api', $csv);
        $this->assertStringNotContainsString('legacy-api', $csv);

        // Request Logs JSON filtered by onlyErrors = true
        $reqExport = DataExport::query()->create(['export_type' => 'request_logs', 'format' => 'json', 'filters' => ['onlyErrors' => true], 'status' => 'queued']);
        $reqExport = $service->run($reqExport);
        $this->assertSame('completed', $reqExport->status);
        $this->assertSame(1, $reqExport->row_count);
        $json = json_decode(Storage::disk('local')->get($reqExport->path), true);
        $this->assertSame('req-err-1', $json[0]['request_id']);

        // Audit Logs JSON redacts sensitive metadata keys
        $auditExport = DataExport::query()->create(['export_type' => 'audit_logs', 'format' => 'json', 'filters' => ['action' => 'slack'], 'status' => 'queued']);
        $auditExport = $service->run($auditExport);
        $this->assertSame(1, $auditExport->row_count);
        $auditJson = json_decode(Storage::disk('local')->get($auditExport->path), true);
        $this->assertSame('[REDACTED]', $auditJson[0]['metadata']['webhook_url']);
    }

    public function test_viewer_is_forbidden_from_new_management_modules_and_downloads(): void
    {
        $this->seedPermissions();
        Storage::fake('local');

        $viewer = User::factory()->create(['is_admin' => true]);
        $viewer->assignRole('Viewer');

        $admin = User::factory()->create(['is_admin' => true]);
        $admin->assignRole('Super Admin');

        Storage::disk('local')->put('backups/test.sql', 'SELECT 1;');
        $backup = DatabaseBackup::query()->create([
            'user_id' => $admin->id,
            'filename' => 'test.sql',
            'disk' => 'local',
            'path' => 'backups/test.sql',
            'size_bytes' => 9,
            'status' => 'completed',
        ]);

        Storage::disk('local')->put('exports/test.csv', "id\n1\n");
        $export = DataExport::query()->create([
            'user_id' => $admin->id,
            'export_type' => 'routes',
            'format' => 'csv',
            'disk' => 'local',
            'path' => 'exports/test.csv',
            'row_count' => 1,
            'status' => 'completed',
        ]);

        $this->actingAs($viewer)->get('/integrations')->assertForbidden();
        $this->actingAs($viewer)->get('/slack')->assertForbidden();
        $this->actingAs($viewer)->get('/backups')->assertForbidden();
        $this->actingAs($viewer)->get("/backups/{$backup->id}/download")->assertForbidden();
        $this->actingAs($viewer)->get('/exports')->assertForbidden();
        $this->actingAs($viewer)->get("/exports/{$export->id}/download")->assertForbidden();

        $this->actingAs($admin)->get('/integrations')->assertOk();
        $this->actingAs($admin)->get('/slack')->assertOk();
        $this->actingAs($admin)->get('/backups')->assertOk();
        $this->actingAs($admin)->get("/backups/{$backup->id}/download")->assertOk();
        $this->actingAs($admin)->get('/exports')->assertOk();
        $this->actingAs($admin)->get("/exports/{$export->id}/download")->assertOk();
    }
}
