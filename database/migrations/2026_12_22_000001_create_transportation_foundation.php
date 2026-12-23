<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            throw new RuntimeException('Royal Transportation requires PostgreSQL.');
        }
        foreach (['rt_transport_providers', 'rt_vehicles', 'rt_drivers', 'users'] as $table) {
            if (!Schema::hasTable($table)) {
                throw new RuntimeException("Missing prerequisite table: {$table}");
            }
        }
        foreach (['rt_transport_partners', 'rt_transport_vehicles', 'rt_transport_drivers', 'rt_transport_applications'] as $table) {
            if (Schema::hasTable($table)) {
                throw new RuntimeException("Conflicting transportation setup: {$table}. Review existing schema before migrating.");
            }
        }

        // Extend Royal's existing provider records; never duplicate or relink them.
        Schema::table('rt_transport_providers', function (Blueprint $table) {
            // Existing id, supplier_id, company_name and status are retained.
            // Nullable new fields preserve existing provider records without inventing data.
            $table->string('partner_type', 20)->nullable()->index();
            $table->string('email', 254)->nullable()->index();
            $table->string('phone', 32)->nullable();
            $table->string('whatsapp', 32)->nullable();
            $table->char('country_code', 2)->nullable();
            $table->string('region', 120)->nullable();
            $table->string('city', 120)->nullable();
            $table->text('address')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->boolean('owner_is_driver')->default(false);
            // Individual-only details. Encrypted via the Partner model.
            $table->char('nationality_code', 2)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('identity_type', 30)->nullable();
            $table->text('identity_number')->nullable();
            // Company-only details.
            $table->string('legal_name', 200)->nullable();
            $table->string('trade_name', 200)->nullable();
            $table->string('commercial_registration_number', 100)->nullable();
            $table->text('tax_registration_number')->nullable();
            $table->string('transportation_license_number', 120)->nullable();
            $table->string('representative_name', 200)->nullable();
            $table->text('representative_identity_number')->nullable();
            $table->timestampTz('activated_at')->nullable();
            $table->timestampsTz();
            $table->unique(['country_code', 'commercial_registration_number'], 'rt_tp_company_registration_uq');
        });

        Schema::create('rt_transport_applications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('provider_id');
            $table->string('application_no', 50)->unique();
            $table->string('application_type', 24)->default('onboarding');
            $table->string('source', 20); // website, admin
            $table->string('status', 32)->default('draft')->index();
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampTz('review_started_at')->nullable();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampTz('rejected_at')->nullable();
            $table->text('decision_reason')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->foreign('provider_id')->references('id')->on('rt_transport_providers')->restrictOnDelete();
            $table->unique(['provider_id', 'id'], 'rt_ta_provider_id_uq');
            $table->index(['provider_id', 'status'], 'rt_ta_partner_status_idx');
        });

        Schema::create('rt_transport_vehicle_categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 60)->unique();
            $table->string('name_en', 120);
            $table->string('name_ar', 120);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestampsTz();
        });

        Schema::table('rt_vehicles', function (Blueprint $table) {
            // Existing id, provider_id, vehicle_class, plate_number, seats, status retained.
            $table->uuid('application_id')->nullable();
            $table->string('brand', 100)->nullable();
            $table->string('model', 100)->nullable();
            $table->unsignedSmallInteger('manufacturing_year')->nullable();
            $table->string('color', 60)->nullable();
            // Normalize VIN and plate numbers before insert/update.
            // Do not expose either value in public API responses.
            $table->string('vin', 50)->nullable()->unique();
            $table->char('plate_country_code', 2)->nullable();
            $table->string('plate_region', 100)->nullable();
            $table->string('plate_key', 200)->nullable()->unique(); // normalized country/region/plate, new managed fleet only
            $table->text('engine_number')->nullable(); // encrypted
            $table->string('fuel_type', 30)->nullable();
            $table->string('transmission_type', 30)->nullable();
            // Existing seats is the capacity field; do not duplicate it.
            $table->unsignedSmallInteger('luggage_capacity')->nullable();
            $table->unsignedInteger('mileage_km')->nullable();
            $table->boolean('air_conditioning')->nullable();
            $table->string('ownership_type', 30)->nullable();
            $table->date('registration_expires_at')->nullable();
            $table->date('insurance_expires_at')->nullable();
            $table->date('last_maintenance_at')->nullable();
            $table->json('accessibility_features')->nullable();
            $table->string('approval_status', 24)->nullable()->index();
            $table->string('operation_status', 24)->nullable()->index();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampsTz();
            $table->foreign(['provider_id', 'application_id'], 'rt_tv_application_fk')
                ->references(['provider_id', 'id'])->on('rt_transport_applications')->restrictOnDelete();
            $table->unique(['provider_id', 'id'], 'rt_tv_provider_id_uq');
        });
        // Future inserts default to pending, without rewriting historical rows.
        DB::statement("ALTER TABLE rt_vehicles ALTER COLUMN status SET DEFAULT 'pending', ALTER COLUMN approval_status SET DEFAULT 'pending', ALTER COLUMN operation_status SET DEFAULT 'inactive'");
        DB::statement("ALTER TABLE rt_vehicles ADD CONSTRAINT rt_tv_managed_status_check CHECK (application_id IS NULL OR (approval_status IS NOT NULL AND operation_status IS NOT NULL AND (status <> 'active' OR approval_status = 'approved') AND (operation_status NOT IN ('available','on_trip') OR approval_status = 'approved')))");

        Schema::table('rt_drivers', function (Blueprint $table) {
            // Existing id, provider_id, full_name, phone, status retained.
            $table->uuid('application_id')->nullable();
            $table->boolean('is_partner_owner')->default(false);
            // Owner-drivers retain the required legacy full_name and reuse partner identity details.
            $table->char('nationality_code', 2)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('gender', 24)->nullable();
            $table->string('identity_type', 30)->nullable();
            $table->text('identity_number')->nullable();
            $table->string('email', 254)->nullable();
            $table->text('address')->nullable();
            $table->text('driving_license_number')->nullable();
            $table->string('driving_license_type', 60)->nullable();
            $table->char('license_country_code', 2)->nullable();
            $table->date('license_issued_at')->nullable();
            $table->date('license_expires_at')->nullable();
            $table->unsignedSmallInteger('experience_years')->nullable();
            $table->json('spoken_languages')->nullable();
            $table->text('emergency_contact_name')->nullable();
            $table->text('emergency_contact_phone')->nullable();
            $table->string('approval_status', 24)->nullable()->index();
            $table->string('operation_status', 24)->nullable()->index();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampsTz();
            $table->foreign(['provider_id', 'application_id'], 'rt_td_application_fk')
                ->references(['provider_id', 'id'])->on('rt_transport_applications')->restrictOnDelete();
            $table->unique(['provider_id', 'id'], 'rt_td_provider_id_uq');
        });
        DB::statement("ALTER TABLE rt_drivers ALTER COLUMN status SET DEFAULT 'pending', ALTER COLUMN approval_status SET DEFAULT 'pending', ALTER COLUMN operation_status SET DEFAULT 'offline'");
        DB::statement("CREATE UNIQUE INDEX rt_td_owner_driver_uq ON rt_drivers (provider_id) WHERE is_partner_owner = true");
        DB::statement("ALTER TABLE rt_drivers ADD CONSTRAINT rt_td_managed_status_check CHECK (application_id IS NULL OR (approval_status IS NOT NULL AND operation_status IS NOT NULL AND (status <> 'active' OR approval_status = 'approved') AND (operation_status NOT IN ('available','on_trip') OR approval_status = 'approved')))");

        Schema::create('rt_transport_bank_accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('provider_id');
            $table->uuid('application_id');
            $table->string('account_holder_name', 200);
            $table->string('bank_name', 200);
            $table->char('country_code', 2);
            $table->text('account_number')->nullable();
            $table->text('iban')->nullable();
            $table->string('swift_code', 20)->nullable();
            $table->char('currency', 3);
            $table->string('status', 24)->default('pending')->index();
            $table->timestampTz('verified_at')->nullable();
            $table->timestampsTz();
            $table->foreign('provider_id')->references('id')->on('rt_transport_providers')->restrictOnDelete();
            $table->foreign(['provider_id', 'application_id'], 'rt_tb_application_fk')
                ->references(['provider_id', 'id'])->on('rt_transport_applications')->restrictOnDelete();
            $table->unique(['provider_id', 'id'], 'rt_tb_provider_id_uq');
        });

        Schema::create('rt_transport_coverage_areas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('provider_id')->constrained('rt_transport_providers')->restrictOnDelete();
            $table->char('country_code', 2);
            $table->string('region', 120);
            $table->string('city', 120);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->unique(['provider_id', 'country_code', 'region', 'city'], 'rt_tc_area_uq');
        });

        // Rules are configured by Royal after approval of requirements for each operating country.
        Schema::create('rt_transport_document_requirements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->char('country_code', 2);
            $table->string('partner_type', 20)->default('any'); // any, individual, company
            $table->string('subject_type', 24); // partner, vehicle, driver, bank_account
            $table->string('document_type', 70);
            $table->boolean('is_required')->default(true);
            $table->boolean('requires_expiry_date')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->unique(['country_code','partner_type','subject_type','document_type'], 'rt_tdr_rule_uq');
        });

        Schema::create('rt_transport_documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('provider_id');
            $table->uuid('application_id');
            $table->uuid('vehicle_id')->nullable();
            $table->uuid('driver_id')->nullable();
            $table->uuid('bank_account_id')->nullable();
            $table->string('subject_type', 24);
            $table->string('document_type', 70);
            $table->string('disk', 60)->default('local');
            $table->text('storage_path'); // private disk, never a public URL
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->date('issued_at')->nullable();
            $table->date('expires_at')->nullable();
            $table->string('status', 24)->default('pending')->index();
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('review_reason')->nullable();
            $table->uuid('replaces_document_id')->nullable();
            $table->timestampsTz();
            $table->foreign('provider_id')->references('id')->on('rt_transport_providers')->restrictOnDelete();
            $table->foreign(['provider_id','application_id'], 'rt_tdoc_application_fk')->references(['provider_id','id'])->on('rt_transport_applications')->restrictOnDelete();
            $table->foreign(['provider_id','vehicle_id'], 'rt_tdoc_vehicle_fk')->references(['provider_id','id'])->on('rt_vehicles')->restrictOnDelete();
            $table->foreign(['provider_id','driver_id'], 'rt_tdoc_driver_fk')->references(['provider_id','id'])->on('rt_drivers')->restrictOnDelete();
            $table->foreign(['provider_id','bank_account_id'], 'rt_tdoc_bank_fk')->references(['provider_id','id'])->on('rt_transport_bank_accounts')->restrictOnDelete();
            $table->unique(['provider_id','id'], 'rt_tdoc_provider_id_uq');
            $table->foreign(['provider_id','replaces_document_id'], 'rt_tdoc_replacement_fk')->references(['provider_id','id'])->on('rt_transport_documents')->restrictOnDelete();
            $table->index(['application_id','status'], 'rt_tdoc_app_status_idx');
        });
        DB::statement("ALTER TABLE rt_transport_documents ADD CONSTRAINT rt_tdoc_subject_check CHECK ((subject_type = 'partner' AND vehicle_id IS NULL AND driver_id IS NULL AND bank_account_id IS NULL) OR (subject_type = 'vehicle' AND vehicle_id IS NOT NULL AND driver_id IS NULL AND bank_account_id IS NULL) OR (subject_type = 'driver' AND vehicle_id IS NULL AND driver_id IS NOT NULL AND bank_account_id IS NULL) OR (subject_type = 'bank_account' AND vehicle_id IS NULL AND driver_id IS NULL AND bank_account_id IS NOT NULL))");

        Schema::create('rt_transport_inspections', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('provider_id');
            $table->uuid('application_id');
            $table->uuid('vehicle_id');
            $table->string('status', 24)->default('pending')->index();
            $table->timestampTz('scheduled_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->string('location', 250)->nullable();
            $table->foreignId('inspector_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->json('checklist')->nullable();
            $table->text('notes')->nullable();
            $table->timestampsTz();
            $table->foreign(['provider_id','application_id'], 'rt_ti_application_fk')->references(['provider_id','id'])->on('rt_transport_applications')->restrictOnDelete();
            $table->foreign(['provider_id','vehicle_id'], 'rt_ti_vehicle_fk')->references(['provider_id','id'])->on('rt_vehicles')->restrictOnDelete();
        });

        // Fleet-level driver/car pairing, not the existing trip/booking assignment table.
        Schema::create('rt_transport_fleet_assignments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('provider_id');
            $table->uuid('vehicle_id');
            $table->uuid('driver_id');
            $table->string('status', 24)->default('pending')->index();
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('ends_at')->nullable();
            $table->timestampsTz();
            $table->foreign(['provider_id','vehicle_id'], 'rt_tda_vehicle_fk')->references(['provider_id','id'])->on('rt_vehicles')->restrictOnDelete();
            $table->foreign(['provider_id','driver_id'], 'rt_tda_driver_fk')->references(['provider_id','id'])->on('rt_drivers')->restrictOnDelete();
            $table->index(['vehicle_id','status'], 'rt_tda_vehicle_status_idx');
            $table->index(['driver_id','status'], 'rt_tda_driver_status_idx');
        });

        Schema::create('rt_transport_activity_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('provider_id');
            $table->uuid('application_id');
            $table->string('actor_type', 24); // admin, partner, system
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('event', 70);
            $table->string('subject_type', 40);
            $table->uuid('subject_id')->nullable();
            $table->string('previous_status', 32)->nullable();
            $table->string('new_status', 32)->nullable();
            $table->text('reason')->nullable();
            $table->boolean('is_internal')->default(true);
            $table->timestampTz('created_at')->useCurrent();
            $table->foreign(['provider_id','application_id'], 'rt_tal_application_fk')->references(['provider_id','id'])->on('rt_transport_applications')->restrictOnDelete();
            $table->index(['application_id','created_at'], 'rt_tal_application_time_idx');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Royal transportation schema rollback is intentionally disabled; use a disposable test database.');
    }
};
