<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('rt_bank_accounts', function (Blueprint $t) {
            $t->string('iban')->nullable()->change();
            $t->string('swift', 32)->nullable();
            $t->boolean('details_confirmed')->default(false);
            $t->string('provision_key')->nullable()->unique();
        });
        Schema::table('rt_wallet_topup_requests', function (Blueprint $t) {
            $t->timestampTz('expires_at')->nullable()->change();
            $t->string('workflow_version', 24)->nullable()->index();
            $t->string('input_hash', 64)->nullable();
            $t->bigInteger('verified_amount_cents')->nullable();
            $t->string('verified_currency', 3)->nullable();
            $t->bigInteger('credited_amount_cents')->nullable();
            $t->string('bank_reference', 120)->nullable();
            $t->string('bank_reference_key', 64)->nullable()->unique();
            $t->text('decision_reason')->nullable();
            $t->string('decision_hash', 64)->nullable();
            $t->string('receipt_sha256', 64)->nullable();
            $t->string('receipt_mime', 40)->nullable();
        });
        Schema::create('rt_bank_transfer_events', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('request_id')->constrained('rt_wallet_topup_requests');
            $t->string('event', 32);
            $t->foreignId('actor_id')->constrained('users');
            $t->jsonb('details');
            $t->timestampTz('created_at');
            $t->timestampTz('notified_at')->nullable();
            $t->timestampTz('retry_at')->nullable();
            $t->string('notification_error', 64)->nullable();
            $t->unique(['request_id', 'event']);
        });
        // Use Laravel's existing database notification channel, never B2B channels for Admin notices.
        Schema::create('notifications', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('type');
            $t->morphs('notifiable');
            $t->text('data');
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
        });
        DB::table('rt_permissions')->insertOrIgnore([
            'code' => 'wallet_topups.adjust', 'description' => 'Adjust verified bank-transfer funding amount',
        ]);
        // Approval and adjustment remain distinct grants. Do not auto-grant the new permission.
    }

    public function down(): void
    {
        // Financial approval/history is intentionally irreversible through automated rollback.
        throw new RuntimeException('Restore application images without dropping bank-transfer financial history.');
    }
};
