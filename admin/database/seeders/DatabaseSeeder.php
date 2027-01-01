<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database with an initial admin user and sample gateway entities.
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissions = [
            'dashboard.view',
            'users.view', 'users.create', 'users.update', 'users.delete',
            'roles.view', 'roles.manage',
            'routes.view', 'routes.manage',
            'upstreams.view', 'upstreams.manage',
            'api_clients.manage', 'api_keys.manage',
            'rate_limits.manage',
            'incidents.view', 'incidents.manage',
            'redis.view', 'database.view', 'reverb.view',
            'audit_logs.view', 'settings.manage',
            'gateway_requests.view',
            'integrations.manage', 'slack.manage',
            'backups.create', 'backups.download', 'backups.delete',
            'exports.request_logs', 'exports.audit_logs', 'exports.routes',
        ];

        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $superAdmin = Role::findOrCreate('Super Admin', 'web');
        $superAdmin->syncPermissions($permissions);

        $administrator = Role::findOrCreate('Administrator', 'web');
        $administrator->syncPermissions([
            'dashboard.view', 'routes.view', 'routes.manage',
            'upstreams.view', 'upstreams.manage',
            'api_clients.manage', 'api_keys.manage', 'rate_limits.manage',
            'incidents.view', 'incidents.manage', 'redis.view', 'database.view',
            'reverb.view', 'audit_logs.view', 'gateway_requests.view',
            'integrations.manage', 'slack.manage',
            'exports.request_logs', 'exports.routes',
        ]);

        $operator = Role::findOrCreate('Operator', 'web');
        $operator->syncPermissions([
            'dashboard.view', 'routes.view', 'upstreams.view',
            'incidents.view', 'incidents.manage', 'redis.view',
            'database.view', 'reverb.view', 'audit_logs.view',
            'gateway_requests.view',
        ]);

        $viewer = Role::findOrCreate('Viewer', 'web');
        $viewer->syncPermissions([
            'dashboard.view', 'routes.view', 'upstreams.view',
            'incidents.view', 'redis.view', 'database.view',
            'reverb.view', 'audit_logs.view',
            'gateway_requests.view',
        ]);

    }
}
