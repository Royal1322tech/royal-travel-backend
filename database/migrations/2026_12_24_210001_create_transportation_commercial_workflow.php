<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration {
    public function up(): void
    {
        Schema::create('rt_transport_commercial_settings', function (Blueprint $t) {
            $t->unsignedSmallInteger('id')->primary();
            $t->unsignedInteger('rental_lead_minutes')->default(1440);
            $t->unsignedInteger('chauffeur_lead_minutes')->default(1440);
            $t->unsignedInteger('buffer_minutes')->default(30);
            $t->unsignedInteger('hold_minutes')->default(30);
            $t->timestampsTz();
        });
        DB::table('rt_transport_commercial_settings')->insert(['id'=>1,'created_at'=>now(),'updated_at'=>now()]);
        Schema::create('rt_transport_rental_packages', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('code',64)->unique();
            $t->string('name_en',120); $t->string('name_ar',120);
            $t->text('description_en')->nullable(); $t->text('description_ar')->nullable();
            $t->string('duration_type',16);
            $t->unsignedInteger('duration_minutes')->nullable();
            $t->unsignedInteger('min_duration_minutes')->nullable();
            $t->unsignedInteger('max_duration_minutes')->nullable();
            $t->unsignedInteger('sort_order')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestampsTz();
        });
        DB::statement("ALTER TABLE rt_transport_rental_packages ADD CONSTRAINT rt_trp_duration_check CHECK ((duration_type='fixed' AND duration_minutes IS NOT NULL AND duration_minutes>0 AND min_duration_minutes IS NULL AND max_duration_minutes IS NULL) OR (duration_type IN ('flexible','custom') AND duration_minutes IS NULL AND min_duration_minutes IS NOT NULL AND max_duration_minutes IS NOT NULL AND min_duration_minutes>0 AND max_duration_minutes>=min_duration_minutes))");
        Schema::create('rt_transport_distance_rates', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('provider_id')->nullable()->constrained('rt_transport_providers')->restrictOnDelete();
            $t->foreignUuid('vehicle_id')->nullable()->constrained('rt_vehicles')->restrictOnDelete();
            $t->string('scope_type',16);
            $t->uuid('scope_id');
            $t->char('currency',3);
            $t->string('pricing_mode',16); // per_km or manual (explicit override)
            $t->unsignedBigInteger('rate_minor')->nullable();
            $t->unsignedInteger('max_distance_km')->nullable();
            $t->unsignedBigInteger('minimum_minor')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestampsTz();
            $t->unique(['scope_type','scope_id','currency'],'rt_tdr_scope_currency_uq');
        });
        DB::statement("ALTER TABLE rt_transport_distance_rates ADD CONSTRAINT rt_tdr_scope_check CHECK ((scope_type='vehicle' AND vehicle_id IS NOT NULL AND provider_id IS NULL AND scope_id=vehicle_id) OR (scope_type='provider' AND provider_id IS NOT NULL AND vehicle_id IS NULL AND scope_id=provider_id))");
        DB::statement("ALTER TABLE rt_transport_distance_rates ADD CONSTRAINT rt_tdr_price_check CHECK (currency IN ('USD','SAR','EGP') AND ((pricing_mode='manual' AND rate_minor IS NULL) OR (pricing_mode='per_km' AND rate_minor IS NOT NULL AND rate_minor>0)) AND (max_distance_km IS NULL OR max_distance_km>0) AND (minimum_minor IS NULL OR minimum_minor>=0))");
        Schema::create('rt_transport_requests', function (Blueprint $t) {
            $t->uuid('id')->primary(); $t->string('request_no',48)->unique();
            $t->foreignUuid('company_id')->constrained('rt_companies')->restrictOnDelete();
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->string('service_type',24); $t->string('trip_type',24)->nullable();
            $t->foreignUuid('rental_package_id')->nullable()->constrained('rt_transport_rental_packages')->restrictOnDelete();
            $t->string('country_code',2); $t->string('city',120);
            $t->timestampTz('pickup_at'); $t->timestampTz('dropoff_at')->nullable();
            $t->unsignedInteger('passengers'); $t->unsignedInteger('luggage')->default(0);
            $t->string('category_code',64)->nullable(); $t->char('currency',3);
            $t->jsonb('journey'); $t->jsonb('route_estimate')->nullable();
            $t->string('contact_name',150); $t->string('contact_phone',40);
            $t->string('contact_email',254); $t->text('notes')->nullable();
            $t->string('status',32)->default('pending_review');
            $t->string('request_key',100); $t->char('request_hash',64);
            $t->uuid('accepted_quote_id')->nullable();
            $t->timestampTz('hold_expires_at')->nullable();
            $t->foreignUuid('booking_id')->nullable()->unique()->constrained('rt_bookings')->restrictOnDelete();
            $t->timestampsTz();
            $t->unique(['company_id','created_by','request_key'],'rt_tr_request_key_uq');
            $t->index(['service_type','status','pickup_at'],'rt_tr_service_status_idx');
            $t->index(['company_id','created_by','created_at'],'rt_tr_owned_idx');
        });
        Schema::create('rt_transport_request_items', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('request_id')->constrained('rt_transport_requests')->restrictOnDelete();
            $t->foreignUuid('vehicle_id')->nullable()->constrained('rt_vehicles')->restrictOnDelete();
            $t->jsonb('vehicle_snapshot')->nullable();
            $t->unsignedBigInteger('estimate_minor')->nullable();
            $t->string('estimate_reason',40)->nullable();
            $t->string('status',24)->default('pending');
            $t->timestampsTz();
            $t->unique(['request_id','vehicle_id'],'rt_tri_vehicle_uq');
        });
        Schema::create('rt_transport_quotations', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('request_id')->constrained('rt_transport_requests')->restrictOnDelete();
            $t->foreignUuid('request_item_id')->constrained('rt_transport_request_items')->restrictOnDelete();
            $t->foreignUuid('vehicle_id')->constrained('rt_vehicles')->restrictOnDelete();
            $t->foreignUuid('driver_id')->constrained('rt_drivers')->restrictOnDelete();
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->char('currency',3);
            $t->unsignedBigInteger('supplier_cost_minor'); $t->unsignedBigInteger('royal_commission_minor');
            $t->unsignedBigInteger('extra_minor')->default(0); $t->unsignedBigInteger('total_minor');
            $t->jsonb('vehicle_snapshot'); $t->jsonb('windows');
            $t->text('terms')->nullable();
            $t->string('status',24)->default('sent');
            $t->timestampTz('expires_at'); $t->timestampsTz();
            $t->index(['request_id','status'],'rt_tq_request_status_idx');
        });
        Schema::table('rt_transport_requests', function (Blueprint $t) {
            $t->foreign('accepted_quote_id','rt_tr_accepted_quote_fk')->references('id')->on('rt_transport_quotations')->restrictOnDelete();
        });
        Schema::create('rt_transport_commercial_blocks', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('vehicle_id')->nullable()->constrained('rt_vehicles')->restrictOnDelete();
            $t->foreignUuid('driver_id')->nullable()->constrained('rt_drivers')->restrictOnDelete();
            $t->foreignUuid('request_id')->nullable()->constrained('rt_transport_requests')->restrictOnDelete();
            $t->string('kind',24); // manual or hold
            $t->timestampTz('starts_at'); $t->timestampTz('ends_at'); $t->timestampTz('expires_at')->nullable();
            $t->text('reason')->nullable(); $t->timestampTz('released_at')->nullable();
            $t->timestampsTz();
            $t->index(['vehicle_id','starts_at','ends_at'],'rt_tcb_vehicle_time_idx');
            $t->index(['driver_id','starts_at','ends_at'],'rt_tcb_driver_time_idx');
        });
        DB::statement("ALTER TABLE rt_transport_commercial_blocks ADD CONSTRAINT rt_tcb_window_check CHECK (ends_at>starts_at AND (vehicle_id IS NOT NULL OR driver_id IS NOT NULL))");
        Schema::create('rt_transport_request_events', function (Blueprint $t) {
            $t->id(); $t->foreignUuid('request_id')->constrained('rt_transport_requests')->restrictOnDelete();
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->string('event',40); $t->jsonb('details')->nullable(); $t->timestampTz('created_at');
        });
        $role = DB::table('rt_roles')->where('portal','admin')->where('code','super_admin')->value('id');
        foreach (['transportation.commercial.view'=>'View transportation enquiries and bookings','transportation.commercial.manage'=>'Manage transportation quotes and availability','transportation.commercial.settings'=>'Manage transportation rates, lead times and packages'] as $code=>$description) {
            DB::table('rt_permissions')->updateOrInsert(['code'=>$code],['description'=>$description]);
            if ($role) DB::table('rt_role_permissions')->insertOrIgnore(['role_id'=>$role,'permission_id'=>DB::table('rt_permissions')->where('code',$code)->value('id')]);
        }
    }
    public function down(): void
    {
        Schema::table('rt_transport_requests',fn(Blueprint $t)=>$t->dropForeign('rt_tr_accepted_quote_fk'));
        foreach (['rt_transport_request_events','rt_transport_commercial_blocks','rt_transport_quotations','rt_transport_request_items','rt_transport_requests','rt_transport_distance_rates','rt_transport_rental_packages','rt_transport_commercial_settings'] as $table) Schema::dropIfExists($table);
        // Permission records are intentionally retained to avoid deleting assigned roles.
    }
};
