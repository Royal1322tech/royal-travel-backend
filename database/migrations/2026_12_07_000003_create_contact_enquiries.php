<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('rt_contact_enquiries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('reference', 40)->unique();
            $table->char('idempotency_hash', 64)->unique();
            $table->char('request_hash', 64);
            $table->foreignId('submitted_by')->nullable()->constrained('users');
            $table->string('name', 100);
            $table->string('email', 254);
            $table->string('phone', 35)->nullable();
            $table->char('country', 2)->nullable();
            $table->string('company', 160)->nullable();
            $table->string('subject', 160);
            $table->text('message');
            $table->string('status', 24)->default('new');
            $table->foreignId('assigned_to')->nullable()->constrained('users');
            $table->string('notification_state', 24)->default('pending');
            $table->unsignedInteger('notification_attempts')->default(0);
            $table->timestampTz('notification_updated_at');
            $table->timestampTz('notification_next_attempt_at');
            $table->timestampsTz();
            $table->index(['status', 'created_at']);
            $table->index(['notification_state', 'notification_next_attempt_at']);
        });
        Schema::create('rt_contact_enquiry_notes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('enquiry_id')->constrained('rt_contact_enquiries');
            $table->foreignId('actor_id')->constrained('users');
            $table->text('note');
            $table->timestampTz('created_at');
        });
        foreach (['contact_enquiries.view', 'contact_enquiries.manage'] as $code) {
            DB::table('rt_permissions')->insertOrIgnore(['code' => $code, 'description' => $code]);
            $permission = DB::table('rt_permissions')->where('code', $code)->value('id');
            foreach (DB::table('rt_roles')->where('portal', 'admin')->where('code', 'super_admin')->pluck('id') as $role) {
                DB::table('rt_role_permissions')->insertOrIgnore(['role_id' => $role, 'permission_id' => $permission]);
            }
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve stored contact enquiries, notes and permission grants.');
    }
};
