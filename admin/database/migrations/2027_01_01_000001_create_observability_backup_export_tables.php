<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 60)->unique();
            $table->boolean('enabled')->default(false);
            $table->json('config')->nullable();
            $table->text('secret')->nullable();
            $table->string('last_status', 40)->nullable();
            $table->text('last_error')->nullable();
            $table->timestamp('last_tested_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('notification_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->string('channel', 30)->default('slack')->index();
            $table->string('event_id', 100)->nullable()->unique();
            $table->string('event_type', 80)->index();
            $table->string('severity', 20)->default('warning')->index();
            $table->string('service_name', 120)->nullable();
            $table->string('route_path', 255)->nullable();
            $table->string('status', 30)->default('pending')->index();
            $table->unsignedInteger('attempts')->default(0);
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->text('error_message')->nullable();
            $table->json('payload')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });

        Schema::create('database_backups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('filename', 255);
            $table->string('disk', 40)->default('local');
            $table->string('path', 500);
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->boolean('include_request_logs')->default(true);
            $table->boolean('include_audit_logs')->default(true);
            $table->string('status', 30)->default('queued')->index();
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('data_exports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('export_type', 40)->index();
            $table->string('format', 10);
            $table->json('filters')->nullable();
            $table->string('status', 30)->default('queued')->index();
            $table->unsignedInteger('row_count')->nullable();
            $table->string('disk', 40)->default('local');
            $table->string('path', 500)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        // Register new Spatie permissions non-destructively.
        if (Schema::hasTable('permissions') && Schema::hasTable('roles')) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            $newPermissions = [
                'integrations.manage',
                'slack.manage',
                'backups.create',
                'backups.download',
                'backups.delete',
                'exports.request_logs',
                'exports.audit_logs',
                'exports.routes',
            ];

            foreach ($newPermissions as $permission) {
                Permission::findOrCreate($permission, 'web');
            }

            $superAdmin = Role::query()->where('name', 'Super Admin')->where('guard_name', 'web')->first();
            $superAdmin?->givePermissionTo($newPermissions);

            $administrator = Role::query()->where('name', 'Administrator')->where('guard_name', 'web')->first();
            $administrator?->givePermissionTo([
                'integrations.manage',
                'slack.manage',
                'exports.request_logs',
                'exports.routes',
            ]);

            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('data_exports');
        Schema::dropIfExists('database_backups');
        Schema::dropIfExists('notification_deliveries');
        Schema::dropIfExists('integration_settings');
    }
};
