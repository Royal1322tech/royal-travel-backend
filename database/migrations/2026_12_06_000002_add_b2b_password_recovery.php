<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('b2b_recovery_tokens', function (Blueprint $table): void {
            $table->string('email')->primary();
            $table->foreignUuid('company_id')->nullable()->constrained('rt_companies')->cascadeOnDelete();
            $table->string('token');
            $table->timestamp('created_at')->nullable()->index();
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->uuid('b2b_session_version')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('b2b_recovery_tokens');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('b2b_session_version'));
    }
};
