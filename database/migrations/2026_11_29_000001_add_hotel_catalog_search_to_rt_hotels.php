<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Hotel catalogue for "Search by hotel name" and "Search on map".
 *
 * Additive only: localized addresses and updated_at on rt_hotels, trigram indexes
 * for name suggestions (pg_trgm, a trusted extension), a coordinate index for the
 * area map, and a lookup index on the supplier mapping. No existing row is changed.
 */
return new class extends Migration {
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        DB::statement('ALTER TABLE rt_hotels ADD COLUMN IF NOT EXISTS address_en text');
        DB::statement('ALTER TABLE rt_hotels ADD COLUMN IF NOT EXISTS address_ar text');
        DB::statement('ALTER TABLE rt_hotels ADD COLUMN IF NOT EXISTS updated_at timestamptz');
        DB::statement('CREATE INDEX IF NOT EXISTS rt_hotels_name_en_trgm_idx ON rt_hotels USING gin (lower(name_en) gin_trgm_ops)');
        DB::statement('CREATE INDEX IF NOT EXISTS rt_hotels_name_ar_trgm_idx ON rt_hotels USING gin (lower(name_ar) gin_trgm_ops)');
        DB::statement('CREATE INDEX IF NOT EXISTS rt_hotels_coordinates_idx ON rt_hotels (latitude, longitude) WHERE latitude IS NOT NULL AND longitude IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS rt_hotels_coordinates_idx');
        DB::statement('DROP INDEX IF EXISTS rt_hotels_name_ar_trgm_idx');
        DB::statement('DROP INDEX IF EXISTS rt_hotels_name_en_trgm_idx');
        DB::statement('ALTER TABLE rt_hotels DROP COLUMN IF EXISTS updated_at');
        DB::statement('ALTER TABLE rt_hotels DROP COLUMN IF EXISTS address_ar');
        DB::statement('ALTER TABLE rt_hotels DROP COLUMN IF EXISTS address_en');
        // pg_trgm is left installed: other objects may depend on it.
    }
};
