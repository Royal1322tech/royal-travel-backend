<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            $roles = DB::table('rt_roles')->where('portal', 'admin')->where('code', 'super_admin')->lockForUpdate()->get();
            if ($roles->count() > 1) {
                throw new LogicException('Ambiguous Admin super_admin role.');
            }
            if ($roles->isEmpty()) {
                return; // Fresh installs receive the same grants from the role seeder.
            }
            foreach (['offline_bookings.manage', 'offline_refunds.manage'] as $code) {
                $permission = DB::table('rt_permissions')->where('code', $code)->first();
                if (! $permission) {
                    throw new LogicException("Missing offline permission: {$code}");
                }
                DB::table('rt_role_permissions')->insertOrIgnore([
                    'role_id' => $roles->first()->id, 'permission_id' => $permission->id,
                ]);
            }
        });
    }

    public function down(): void
    {
        // A rollback must not revoke permissions that may have been granted independently.
    }
};
