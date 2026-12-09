<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Customer-safe room type and board captured from the verified prebook rate at draft time.
 * Additive and nullable: existing bookings keep NULL and the voucher shows fallback text.
 */
return new class extends Migration {
    private const COLUMNS = ['room_name', 'meal_code', 'meal_name', 'has_breakfast'];

    public function up(): void
    {
        Schema::table('rt_hotel_booking_details', function (Blueprint $table) {
            $table->string('room_name', 255)->nullable();
            $table->string('meal_code', 64)->nullable();
            $table->string('meal_name', 255)->nullable();
            $table->boolean('has_breakfast')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('rt_hotel_booking_details', function (Blueprint $table) {
            $table->dropColumn(self::COLUMNS);
        });
    }
};
