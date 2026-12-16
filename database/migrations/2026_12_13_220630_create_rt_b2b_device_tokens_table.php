<?php

use Illuminate\Database\Migrations\Migration;

/**
 * Intentionally empty. 2026_12_13_220206 already creates rt_b2b_device_tokens with its full definition;
 * this generated duplicate created the same table again and stopped every migration run.
 * The file stays so databases that may have recorded it keep a consistent history. Rolling it back
 * must not drop the table either, because the first migration owns it.
 */
return new class extends Migration
{
    public function up(): void {}

    public function down(): void {}
};
