<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rt_b2b_notifications', function (Blueprint $table) {

            $table->uuid('id')->primary();

            $table->foreignUuid('company_id')
                ->constrained('rt_companies')
                ->restrictOnDelete();

            $table->foreignId('user_id')
                ->constrained('users')
                ->restrictOnDelete();

            $table->string('type', 100);

            $table->string('title_en');
            $table->string('title_ar');

            $table->text('body_en');
            $table->text('body_ar');

            $table->jsonb('data')->nullable();

            $table->string('action_url', 500)->nullable();

            $table->string('deduplication_key', 150)->nullable();

            $table->timestampTz('read_at')->nullable();

            $table->timestampsTz();

            $table->index(
                ['company_id', 'user_id', 'created_at'],
                'rt_b2b_notif_inbox_idx'
            );

            $table->index(
                ['company_id', 'user_id', 'read_at'],
                'rt_b2b_notif_read_idx'
            );

            $table->unique(
                ['company_id', 'user_id', 'deduplication_key'],
                'rt_b2b_notif_dedup_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rt_b2b_notifications');
    }
};