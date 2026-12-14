<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::transaction(function () {
            $roles = DB::table('rt_roles')->where('portal', 'admin')->where('code', 'super_admin')->lockForUpdate()->get();
            if ($roles->count() > 1) {
                throw new LogicException('Ambiguous Admin super_admin role; review before granting catalog permissions.');
            }
            foreach (['offline_deals.view', 'offline_deals.manage'] as $code) {
                DB::table('rt_permissions')->insertOrIgnore(['code' => $code, 'description' => $code]);
                // Fresh installs seed the role later; the seeder grants the same explicit pair.
                if ($roles->isNotEmpty()) {
                    DB::table('rt_role_permissions')->insertOrIgnore([
                        'role_id' => $roles->first()->id,
                        'permission_id' => DB::table('rt_permissions')->where('code', $code)->value('id'),
                    ]);
                }
            }
        });
    }

    public function down(): void
    {
        // Grants may predate this migration (including an authorized operational repair).
        // Do not revoke existing legitimate access during application rollback.
    }
};
