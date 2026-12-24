<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        foreach (['rt_transport_commercial_settings','rt_transport_commercial_blocks','rt_vehicles','rt_drivers','rt_b2b_finance_accounts','rt_wallet_topup_requests'] as $table) {
            if (!Schema::hasTable($table)) throw new RuntimeException("Required migration missing: {$table}");
        }
        Schema::create('rt_bus_settings', function (Blueprint $t) {
            $t->unsignedInteger('id')->primary();
            $t->unsignedInteger('charter_lead_minutes')->default(1440);
            $t->unsignedInteger('seat_lead_minutes')->default(120);
            $t->unsignedInteger('hold_minutes')->default(30);
            $t->unsignedInteger('bank_hold_minutes')->default(120);
            $t->unsignedInteger('free_cancel_minutes')->default(2880);
            $t->unsignedSmallInteger('late_refund_percent')->default(0);
            $t->timestampsTz();
        });
        DB::statement('ALTER TABLE rt_bus_settings ADD CONSTRAINT rt_bus_settings_valid CHECK (id=1 AND charter_lead_minutes BETWEEN 0 AND 43200 AND seat_lead_minutes BETWEEN 0 AND 43200 AND hold_minutes BETWEEN 5 AND 120 AND bank_hold_minutes BETWEEN 5 AND 1440 AND free_cancel_minutes BETWEEN 0 AND 43200 AND late_refund_percent BETWEEN 0 AND 100)');
        DB::table('rt_bus_settings')->insert(['id'=>1,'created_at'=>now(),'updated_at'=>now()]);
        Schema::create('rt_bus_profiles', function (Blueprint $t) {
            $t->foreignUuid('vehicle_id')->primary()->constrained('rt_vehicles')->restrictOnDelete();
            $t->boolean('charter_enabled')->default(true);
            $t->boolean('seat_enabled')->default(false);
            $t->jsonb('amenities')->nullable();
            $t->timestampsTz();
        });
        Schema::create('rt_bus_packages', function (Blueprint $t) {
            $t->uuid('id')->primary(); $t->string('name_en',120); $t->string('name_ar',120);
            $t->string('duration_type',16); $t->unsignedInteger('duration_minutes')->nullable();
            $t->unsignedInteger('min_duration_minutes')->nullable(); $t->unsignedInteger('max_duration_minutes')->nullable();
            $t->boolean('is_active')->default(true); $t->timestampsTz();
        });
        DB::statement("ALTER TABLE rt_bus_packages ADD CONSTRAINT rt_bus_package_duration CHECK ((duration_type='fixed' AND duration_minutes IS NOT NULL AND duration_minutes>0 AND min_duration_minutes IS NULL AND max_duration_minutes IS NULL) OR (duration_type IN ('flexible','custom') AND duration_minutes IS NULL AND min_duration_minutes IS NOT NULL AND max_duration_minutes IS NOT NULL AND min_duration_minutes>0 AND max_duration_minutes>=min_duration_minutes))");
        Schema::create('rt_bus_rates', function(Blueprint $t) {
            $t->uuid('id')->primary(); $t->string('scope_type',16); $t->uuid('scope_id');
            $t->string('currency',3); $t->string('pricing_mode',16);
            $t->foreignUuid('package_id')->nullable()->constrained('rt_bus_packages')->restrictOnDelete();
            $t->unsignedBigInteger('rate_minor')->nullable(); $t->unsignedBigInteger('minimum_minor')->nullable();
            $t->unsignedInteger('max_distance_km')->nullable(); $t->boolean('is_active')->default(true);
            $t->timestampsTz();
        });
        DB::statement("ALTER TABLE rt_bus_rates ADD CONSTRAINT rt_bus_rate_rule CHECK (scope_type IN ('vehicle','provider') AND currency IN ('USD','EGP','SAR') AND pricing_mode IN ('per_hour','per_day','per_km','per_package','manual') AND ((pricing_mode='per_package' AND package_id IS NOT NULL) OR (pricing_mode<>'per_package' AND package_id IS NULL)) AND ((pricing_mode='manual' AND rate_minor IS NULL) OR (pricing_mode<>'manual' AND rate_minor IS NOT NULL AND rate_minor>0)) AND (max_distance_km IS NULL OR max_distance_km>0))");
        DB::statement('CREATE UNIQUE INDEX rt_bus_rate_uq ON rt_bus_rates(scope_type,scope_id,currency,pricing_mode) WHERE package_id IS NULL');
        DB::statement('CREATE UNIQUE INDEX rt_bus_package_rate_uq ON rt_bus_rates(scope_type,scope_id,currency,package_id) WHERE package_id IS NOT NULL');
        Schema::create('rt_bus_routes', function (Blueprint $t) {
            $t->uuid('id')->primary(); $t->string('name',160); $t->char('country_code',2);
            $t->jsonb('stops'); $t->boolean('is_active')->default(true); $t->timestampsTz();
        });
        Schema::create('rt_bus_departures', function(Blueprint $t) {
            $t->uuid('id')->primary(); $t->foreignUuid('route_id')->constrained('rt_bus_routes')->restrictOnDelete();
            $t->foreignUuid('vehicle_id')->constrained('rt_vehicles')->restrictOnDelete();
            $t->foreignUuid('driver_id')->constrained('rt_drivers')->restrictOnDelete();
            $t->foreignUuid('block_id')->unique()->constrained('rt_transport_commercial_blocks')->restrictOnDelete();
            $t->char('country_code',2); $t->jsonb('stops'); $t->unsignedSmallInteger('capacity');
            $t->timestampTz('starts_at'); $t->timestampTz('ends_at'); $t->string('status',24)->default('scheduled');
            $t->timestampsTz(); $t->index(['country_code','starts_at','status']);
        });
        DB::statement("ALTER TABLE rt_bus_departures ADD CONSTRAINT rt_bus_departure_window CHECK (ends_at>starts_at AND capacity>0)");
        Schema::create('rt_bus_fares', function(Blueprint $t) {
            $t->uuid('id')->primary(); $t->foreignUuid('departure_id')->constrained('rt_bus_departures')->restrictOnDelete();
            $t->unsignedSmallInteger('from_seq'); $t->unsignedSmallInteger('to_seq');
            $t->char('currency',3); $t->unsignedBigInteger('amount_minor')->nullable(); $t->timestampsTz();
            $t->unique(['departure_id','from_seq','to_seq','currency'],'rt_bus_fare_uq');
        });
        DB::statement("ALTER TABLE rt_bus_fares ADD CONSTRAINT rt_bus_fare_rule CHECK (from_seq>=1 AND to_seq>from_seq AND currency IN ('USD','EGP','SAR') AND (amount_minor IS NULL OR amount_minor>0))");
        Schema::create('rt_bus_requests', function(Blueprint $t) {
            $t->uuid('id')->primary(); $t->string('request_no',48)->unique();
            $t->foreignUuid('company_id')->constrained('rt_companies')->restrictOnDelete();
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->string('mode',16); $t->string('status',32)->default('pending_review'); $t->char('currency',3);
            $t->jsonb('journey'); $t->unsignedSmallInteger('passengers'); $t->unsignedSmallInteger('luggage')->default(0);
            $t->unsignedSmallInteger('bus_count')->default(1); $t->jsonb('preferred_vehicles')->nullable();
            $t->timestampTz('pickup_at'); $t->timestampTz('end_at')->nullable();
            $t->string('contact_name',150); $t->string('contact_phone',40); $t->string('contact_email',254); $t->text('notes')->nullable();
            $t->string('request_key',100); $t->char('request_hash',64); $t->uuid('accepted_quote_id')->nullable();
            $t->timestampTz('hold_expires_at')->nullable(); $t->unsignedBigInteger('wallet_minor')->nullable();
            $t->decimal('wallet_fx_rate',24,12)->nullable(); $t->jsonb('cancellation_policy')->nullable();
            $t->foreignUuid('booking_id')->nullable()->unique()->constrained('rt_bookings')->restrictOnDelete();
            $t->unsignedBigInteger('refund_minor')->nullable(); $t->timestampsTz();
            $t->unique(['company_id','created_by','request_key'],'rt_bus_req_key_uq'); $t->index(['mode','status','pickup_at']);
        });
        DB::statement("ALTER TABLE rt_bus_requests ADD CONSTRAINT rt_bus_request_rule CHECK (mode IN ('charter','seat') AND passengers>0 AND bus_count>0 AND currency IN ('USD','SAR','EGP') AND (end_at IS NULL OR end_at>pickup_at))");
        Schema::create('rt_bus_quotes', function(Blueprint $t) {
            $t->uuid('id')->primary(); $t->foreignUuid('request_id')->constrained('rt_bus_requests')->restrictOnDelete();
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete(); $t->string('status',24)->default('sent');
            $t->char('currency',3); $t->unsignedBigInteger('total_minor'); $t->jsonb('allocation'); $t->jsonb('cancellation_policy'); $t->text('terms')->nullable();
            $t->timestampTz('expires_at'); $t->timestampsTz(); $t->index(['request_id','status']);
        });
        DB::statement("ALTER TABLE rt_bus_quotes ADD CONSTRAINT rt_bus_quote_total CHECK (total_minor>0)");
        Schema::table('rt_bus_requests',fn(Blueprint $t)=>$t->foreign('accepted_quote_id','rt_bus_accepted_quote_fk')->references('id')->on('rt_bus_quotes')->restrictOnDelete());
        Schema::create('rt_bus_charter_blocks', function(Blueprint $t) {
            $t->foreignUuid('block_id')->primary()->constrained('rt_transport_commercial_blocks')->restrictOnDelete();
            $t->foreignUuid('request_id')->constrained('rt_bus_requests')->restrictOnDelete();
            $t->foreignUuid('quote_id')->constrained('rt_bus_quotes')->restrictOnDelete();
        });
        Schema::create('rt_bus_seat_reservations', function(Blueprint $t) {
            $t->uuid('id')->primary(); $t->foreignUuid('request_id')->unique()->constrained('rt_bus_requests')->restrictOnDelete();
            $t->foreignUuid('departure_id')->constrained('rt_bus_departures')->restrictOnDelete();
            $t->unsignedSmallInteger('from_seq'); $t->unsignedSmallInteger('to_seq'); $t->unsignedSmallInteger('quantity');
            $t->string('status',24); $t->timestampTz('expires_at')->nullable(); $t->timestampsTz();
            $t->index(['departure_id','status','from_seq','to_seq'],'rt_bus_seat_idx');
        });
        DB::statement("ALTER TABLE rt_bus_seat_reservations ADD CONSTRAINT rt_bus_seat_rule CHECK (from_seq>=1 AND to_seq>from_seq AND quantity>0 AND status IN ('held','confirmed','released'))");
        Schema::create('rt_bus_passengers', function(Blueprint $t) {
            $t->uuid('id')->primary(); $t->foreignUuid('request_id')->constrained('rt_bus_requests')->restrictOnDelete();
            $t->string('full_name',150); $t->string('phone',40)->nullable(); $t->timestampsTz();
        });
        Schema::create('rt_bus_bank_topups', function(Blueprint $t) {
            $t->foreignUuid('topup_id')->primary()->constrained('rt_wallet_topup_requests')->restrictOnDelete();
            $t->foreignUuid('request_id')->constrained('rt_bus_requests')->restrictOnDelete();
            $t->timestampsTz();
        });
        Schema::create('rt_bus_events', function(Blueprint $t) {
            $t->bigIncrements('id'); $t->foreignUuid('request_id')->constrained('rt_bus_requests')->restrictOnDelete();
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete(); $t->string('event',60);
            $t->jsonb('details')->nullable(); $t->timestampTz('created_at');
        });
        foreach (['transportation.bus.view','transportation.bus.manage','transportation.bus.settings','transportation.bus.refund'] as $code) {
            DB::table('rt_permissions')->updateOrInsert(['code'=>$code],['description'=>$code]);
            $id=DB::table('rt_permissions')->where('code',$code)->value('id');
            foreach(DB::table('rt_roles')->where('portal','admin')->where('code','super_admin')->pluck('id') as $role)
                DB::table('rt_role_permissions')->insertOrIgnore(['role_id'=>$role,'permission_id'=>$id]);
        }
    }
    public function down(): void
    {
        throw new RuntimeException('Bus reservations and financial evidence cannot be dropped automatically. Roll back application code and disable feature flags.');
    }
};
