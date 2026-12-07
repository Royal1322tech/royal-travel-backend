<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('rt_b2b_hotel_favorites', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('rt_companies')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('supplier_code', 32);
            $table->unsignedBigInteger('hid');
            $table->jsonb('hotel_content');
            $table->timestampsTz();
            $table->unique(['company_id','user_id','supplier_code','hid'], 'rt_b2b_favorites_identity_unique');
            $table->index(['company_id','user_id','created_at'], 'rt_b2b_favorites_list_idx');
        });
    }
    public function down(): void { Schema::dropIfExists('rt_b2b_hotel_favorites'); }
};
