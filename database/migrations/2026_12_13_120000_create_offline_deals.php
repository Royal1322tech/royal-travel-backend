<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rt_bookings', fn (Blueprint $t) => $t->string('source', 24)->nullable()->index());
        Schema::create('rt_offline_properties', function (Blueprint $t) {
            $t->foreignUuid('id')->primary()->constrained('rt_hotels');
            $t->string('kind', 16);
            $t->string('timezone');
            $t->text('description')->nullable();
            $t->string('phone', 40)->nullable();
            $t->boolean('published')->default(false);
            $t->timestampsTz();
        });
        Schema::create('rt_offline_photos', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('property_id')->constrained('rt_offline_properties');
            $t->string('path');
            $t->string('mime', 40);
            $t->timestampsTz();
        });
        Schema::create('rt_offline_rooms', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('property_id')->constrained('rt_offline_properties');
            $t->string('name');
            $t->unsignedInteger('max_adults');
            $t->unsignedInteger('max_children');
            $t->unsignedInteger('max_child_age');
            $t->timestampsTz();
        });
        Schema::create('rt_offline_offers', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('room_id')->constrained('rt_offline_rooms');
            $t->string('board', 60);
            $t->date('sell_from');
            $t->date('sell_to');
            $t->date('stay_from');
            $t->date('stay_to');
            $t->boolean('published')->default(false);
            $t->boolean('all_companies')->default(false);
            $t->jsonb('company_ids');
            $t->jsonb('policy');
            $t->unsignedInteger('version')->default(1);
            $t->timestampsTz();
        });
        Schema::create('rt_offline_prices', function (Blueprint $t) {
            $t->foreignUuid('offer_id')->constrained('rt_offline_offers');
            $t->date('date');
            $t->bigInteger('net_cents');
            $t->primary(['offer_id', 'date']);
        });
        Schema::create('rt_offline_inventory', function (Blueprint $t) {
            $t->foreignUuid('room_id')->constrained('rt_offline_rooms');
            $t->date('date');
            $t->unsignedInteger('remaining');
            $t->primary(['room_id', 'date']);
        });
        DB::statement('ALTER TABLE rt_offline_prices ADD CHECK (net_cents > 0)');
        DB::statement('ALTER TABLE rt_offline_inventory ADD CHECK (remaining >= 0)');
        Schema::create('rt_offline_quotes', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('company_id')->constrained('rt_companies');
            $t->foreignId('user_id')->constrained('users');
            $t->foreignUuid('offer_id')->constrained('rt_offline_offers');
            $t->jsonb('snapshot');
            $t->timestampTz('expires_at');
            $t->timestampsTz();
        });
        Schema::create('rt_offline_bookings', function (Blueprint $t) {
            $t->foreignUuid('booking_id')->primary()->constrained('rt_bookings');
            $t->foreignUuid('quote_id')->unique()->constrained('rt_offline_quotes');
            $t->string('request_key', 100);
            $t->string('request_hash', 64);
            $t->string('fulfillment', 32);
            $t->string('payment', 24);
            $t->string('cancellation', 32)->nullable();
            $t->string('refund', 32)->nullable();
            $t->string('hotel_reference', 120)->nullable();
            $t->bigInteger('approved_refund_cents')->nullable();
            $t->bigInteger('settled_refund_cents')->nullable();
            $t->foreignId('refund_actor')->nullable()->constrained('users');
            $t->text('refund_reason')->nullable();
            $t->string('decision_hash', 64)->nullable();
            $t->jsonb('snapshot');
            $t->boolean('restocked')->default(false);
            $t->timestampsTz();
        });
        Schema::create('rt_offline_events', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('booking_id')->constrained('rt_offline_bookings', 'booking_id');
            $t->foreignId('actor_id')->constrained('users');
            $t->string('action', 50);
            $t->text('note')->nullable();
            $t->jsonb('details');
            $t->timestampTz('created_at');
            $t->timestampTz('delivered_at')->nullable();
            $t->timestampTz('retry_at')->nullable();
            $t->string('delivery_state', 24)->default('pending');
        });
        foreach (['offline_deals.view', 'offline_deals.manage', 'offline_bookings.manage', 'offline_refunds.manage', 'offline_inventory.restock'] as $code) {
            DB::table('rt_permissions')->insertOrIgnore(['code' => $code, 'description' => $code]);
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Retain offline booking and financial history during application rollback.');
    }
};
