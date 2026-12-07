<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('rt_companies', function (Blueprint $table) {
            $table->boolean('is_personal_account')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('rt_companies', function (Blueprint $table) {
            $table->dropColumn('is_personal_account');
        });
    }
};
