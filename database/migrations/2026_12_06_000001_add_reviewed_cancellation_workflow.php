<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('rt_booking_cancellation_policies', function (Blueprint $table) {
            $table->char('rate_currency', 3)->nullable();
        });

        Schema::table('rt_cancellation_requests', function (Blueprint $table) {
            $table->unsignedSmallInteger('workflow_version')->nullable();
            $table->timestampTz('accepted_at')->nullable();
            $table->jsonb('accepted_supplier_policy')->nullable();
            $table->bigInteger('supplier_charge_cents')->nullable();
            $table->bigInteger('supplier_refund_cents')->nullable();
            $table->char('supplier_currency', 3)->nullable();
            $table->bigInteger('approved_refund_cents')->nullable();
            $table->bigInteger('settled_refund_cents')->nullable();
            $table->unsignedBigInteger('refund_approved_by')->nullable();
            $table->timestampTz('refund_approved_at')->nullable();
            $table->timestampTz('refund_settled_at')->nullable();
            $table->index(['workflow_version', 'refund_status']);
        });

        Schema::create('rt_cancellation_events', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignUuid('request_id')->constrained('rt_cancellation_requests');
            $table->string('event', 48);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->text('reason')->nullable();
            $table->jsonb('details')->nullable();
            $table->text('recipient_encrypted')->nullable();
            $table->string('mail_state', 16)->nullable();
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');
            $table->index(['mail_state', 'updated_at']);
            $table->index(['request_id', 'created_at']);
        });
    }

    public function down(): void
    {
        // Preserve the financial approval and notification audit trail.
    }
};
