<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('rt_group_quotation_requests', function(Blueprint $t){
   $t->uuid('id')->primary(); $t->string('request_no')->unique();
   $t->uuid('company_id')->index(); $t->unsignedBigInteger('customer_user_id')->index();
   $t->string('destination'); $t->date('travel_start_date'); $t->date('travel_end_date');
   $t->unsignedInteger('passengers'); $t->unsignedInteger('rooms_needed');
   $t->string('requested_services',500); $t->string('name'); $t->string('email');
   $t->string('agency_company'); $t->string('subject'); $t->text('message');
   $t->string('status',32)->default('new')->index(); $t->timestampsTz();
  });
  Schema::create('rt_group_quotation_request_events', function(Blueprint $t){
   $t->bigIncrements('id'); $t->foreignUuid('request_id')->constrained('rt_group_quotation_requests');
   $t->unsignedBigInteger('actor_user_id'); $t->string('from_status',32)->nullable(); $t->string('to_status',32);
   $t->text('note')->nullable(); $t->timestampTz('created_at');
  });
 }
 public function down(): void { Schema::dropIfExists('rt_group_quotation_request_events'); Schema::dropIfExists('rt_group_quotation_requests'); }
};
