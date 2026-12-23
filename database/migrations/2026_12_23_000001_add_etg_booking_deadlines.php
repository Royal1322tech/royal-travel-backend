<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('rt_supplier_booking_attempts', function (Blueprint $table) {
            $table->timestampTz('booking_cutoff_at', 6)->nullable();
            $table->timestampTz('final_status_requested_at', 6)->nullable();
            $table->timestampTz('next_order_info_at', 6)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('rt_supplier_booking_attempts', function (Blueprint $table) {
            $table->dropColumn(['booking_cutoff_at', 'final_status_requested_at', 'next_order_info_at']);
        });
    }
};
