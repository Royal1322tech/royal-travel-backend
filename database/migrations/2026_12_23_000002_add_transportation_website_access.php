<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rt_transport_applications', function (Blueprint $table) {
            $table->string('website_token_hash', 64)->nullable();
            $table->timestampTz('website_token_expires_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('rt_transport_applications', function (Blueprint $table) {
            $table->dropColumn(['website_token_hash', 'website_token_expires_at']);
        });
    }
};
