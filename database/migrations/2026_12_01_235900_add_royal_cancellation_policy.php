<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('rt_booking_cancellation_policies', function(Blueprint $t){
   $t->uuid('booking_id')->primary()->references('id')->on('rt_bookings');
   $t->timestampTz('supplier_deadline')->nullable(); $t->timestampTz('royal_deadline')->nullable();
   $t->boolean('verified'); $t->jsonb('supplier_policy'); $t->timestampTz('created_at');
  });
  Schema::table('rt_cancellation_requests', function(Blueprint $t){$t->string('source',24)->nullable(); $t->jsonb('royal_policy_snapshot')->nullable();});
 }
 public function down(): void { throw new \RuntimeException('Financial history: forward-only migration.'); }
};
