<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('rt_supplier_booking_attempts', function (Blueprint $table) {
            $table->timestampTz('next_status_poll_at', 6)->nullable();
            $table->bigInteger('status_poll_count')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('rt_supplier_booking_attempts', function (Blueprint $table) {
            $table->dropColumn(['next_status_poll_at', 'status_poll_count']);
        });
    }
};
