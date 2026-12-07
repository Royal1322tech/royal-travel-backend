<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('rt_special_requests', function (Blueprint $table) {
            $table->smallInteger('delivery_version')->nullable();
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampTz('supplier_accepted_at')->nullable();
            $table->foreignUuid('operations_ticket_id')->nullable()->constrained('rt_support_tickets');
            $table->string('notification_state', 16)->nullable();
            $table->timestampTz('notification_updated_at')->nullable();
        });
        DB::statement('CREATE UNIQUE INDEX rt_special_request_delivery_booking ON rt_special_requests (booking_id) WHERE delivery_version IS NOT NULL');
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve special request delivery and Operations history.');
    }
};
