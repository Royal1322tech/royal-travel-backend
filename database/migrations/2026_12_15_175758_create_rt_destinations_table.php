<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rt_destinations', function (Blueprint $table) {
            $table->unsignedBigInteger('geoname_id')->primary();

            $table->string('name', 200);
            $table->string('ascii_name', 200);
            $table->text('alternate_names')->nullable();

            $table->string('country_code', 2)->index();
            $table->string('country_name', 150);

            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);

            $table->unsignedBigInteger('population')->default(0);
            $table->string('timezone', 100)->nullable();

            $table->timestamps();

            $table->index('name');
            $table->index('ascii_name');
            $table->index('population');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rt_destinations');
    }
};