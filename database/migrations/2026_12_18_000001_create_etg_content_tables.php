<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('rt_etg_hotel_content', function (Blueprint $table) {
            $table->foreignUuid('mapping_id')->constrained('rt_supplier_hotels')->cascadeOnDelete();
            $table->string('environment', 12);
            $table->string('language', 2);
            $table->jsonb('content');
            $table->primary(['mapping_id', 'environment', 'language']);
        });
        Schema::create('rt_etg_sync_progress', function (Blueprint $table) {
            $table->string('scope', 64)->primary();
            $table->dateTime('watermark')->nullable();
            $table->dateTime('started')->nullable();
            $table->jsonb('hids')->nullable();
            $table->integer('position')->default(0);
        });
        Schema::create('rt_etg_request_pacing', function (Blueprint $table) {
            $table->string('environment', 12)->primary();
            $table->bigInteger('next_ms');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rt_etg_request_pacing');
        Schema::dropIfExists('rt_etg_sync_progress');
        Schema::dropIfExists('rt_etg_hotel_content');
    }
};
