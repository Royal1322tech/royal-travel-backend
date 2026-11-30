<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::transaction(function () {
            foreach ([
                'group_quotations.view',
                'group_quotations.manage',
            ] as $code) {
                DB::table('rt_permissions')->insertOrIgnore([
                    'code' => $code,
                    'description' => $code,
                ]);

                $permissionId = DB::table('rt_permissions')
                    ->where('code', $code)->value('id');

                $roles = DB::table('rt_roles')
                    ->where('portal', 'admin')
                    ->where('code', 'super_admin')
                    ->pluck('id');

                foreach ($roles as $roleId) {
                    DB::table('rt_role_permissions')->insertOrIgnore([
                        'role_id' => $roleId,
                        'permission_id' => $permissionId,
                    ]);
                }
            }
        });
    }

    public function down(): void
    {
        // Preserve existing permission grants.
    }
};
