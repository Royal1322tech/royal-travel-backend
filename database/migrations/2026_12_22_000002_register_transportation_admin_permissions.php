<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $role = DB::table('rt_roles')->where('portal', 'admin')->where('code', 'super_admin')->value('id');
        foreach ([
            'transportation.view' => 'View transportation applications and fleet',
            'transportation.manage' => 'Create and edit transportation applications and assets',
            'transportation.review' => 'Review applications and inspections',
            'transportation.documents.verify' => 'Download and verify private transportation documents',
            'transportation.approve' => 'Approve or reject transportation applications',
            'transportation.bank.manage' => 'Manage transportation settlement accounts',
            'transportation.settings.manage' => 'Configure country document requirements and categories',
        ] as $code => $description) {
            DB::table('rt_permissions')->updateOrInsert(['code' => $code], ['description' => $description]);
            if ($role) {
                DB::table('rt_role_permissions')->insertOrIgnore([
                    'role_id' => $role,
                    'permission_id' => DB::table('rt_permissions')->where('code', $code)->value('id'),
                ]);
            }
        }
        foreach ([
            ['sedan', 'Sedan', 'سيدان'], ['suv', 'SUV', 'دفع رباعي'],
            ['luxury', 'Luxury', 'فاخرة'], ['van', 'Van', 'فان'],
            ['minibus', 'Minibus', 'ميني باص'], ['bus', 'Bus', 'حافلة'],
        ] as $i => [$code, $en, $ar]) {
            DB::table('rt_transport_vehicle_categories')->insertOrIgnore([
                'id' => (string) \Illuminate\Support\Str::uuid(), 'code'=>$code,
                'name_en'=>$en,'name_ar'=>$ar,'is_active'=>true,'sort_order'=>$i,
                'created_at'=>now(),'updated_at'=>now(),
            ]);
        }
    }

    public function down(): void
    {
        // Non-destructive: existing role and category relations must be retained.
    }
};
