<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rt_b2b_device_tokens', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();

            $table->foreignUuid('company_id')
                ->constrained('rt_companies')
                ->cascadeOnDelete();

            $table->foreignId('personal_access_token_id')
                ->constrained('personal_access_tokens')
                ->cascadeOnDelete();

            $table->uuid('device_id')->unique();

            $table->text('fcm_token');
            $table->string('token_hash', 64)->unique();

            $table->string('platform', 20);
            $table->string('locale', 5)->default('en');

            $table->boolean('is_active')->default(true);

            $table->timestampTz('last_seen_at')->nullable();

            $table->timestampsTz();

            $table->index([
                'company_id',
                'user_id',
                'is_active'
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rt_b2b_device_tokens');
    }
};