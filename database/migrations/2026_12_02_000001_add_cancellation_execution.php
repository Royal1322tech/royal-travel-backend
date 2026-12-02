<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void { Schema::table('rt_cancellation_requests',function(Blueprint $t){$t->bigInteger('paid_cents')->nullable();$t->bigInteger('refund_cents')->nullable();$t->string('refund_status',32)->nullable();$t->jsonb('supplier_result')->nullable();$t->timestampTz('sent_at')->nullable();$t->timestampTz('supplier_confirmed_at')->nullable();}); }
 public function down(): void {throw new RuntimeException('Forward only financial history');}
};
