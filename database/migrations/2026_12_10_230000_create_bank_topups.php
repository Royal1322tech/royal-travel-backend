<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
 public function up(): void {
  Schema::create('rt_bank_accounts',function(Blueprint $t){$t->id();$t->string('bank_name');$t->string('account_name');$t->string('account_number');$t->string('iban');$t->string('currency',3)->default('USD');$t->boolean('is_active')->default(false);$t->timestamps();});
  Schema::create('rt_wallet_topup_requests',function(Blueprint $t){$t->uuid('id')->primary();$t->foreignUuid('company_id')->constrained('rt_companies');$t->foreignId('user_id')->constrained('users');$t->foreignId('bank_account_id')->constrained('rt_bank_accounts');$t->foreignUuid('booking_id')->nullable()->constrained('rt_bookings');$t->unsignedBigInteger('amount_cents');$t->string('currency',3)->default('USD');$t->string('reference')->unique();$t->string('request_key',100);$t->unique(['company_id','user_id','request_key']);$t->json('bank_snapshot');$t->string('status')->default('instructions')->index();$t->timestampTz('expires_at');$t->timestampTz('submitted_at')->nullable();$t->foreignId('reviewed_by')->nullable()->constrained('users');$t->timestampTz('reviewed_at')->nullable();$t->text('rejection_reason')->nullable();$t->string('confirmation_state')->nullable();$t->string('client_ip',45)->nullable();$t->timestamps();});
  foreach(['wallet_topups.view','wallet_topups.manage','bank_accounts.manage'] as $code){DB::table('rt_permissions')->insertOrIgnore(['code'=>$code,'description'=>$code]);$id=DB::table('rt_permissions')->where('code',$code)->value('id');foreach(DB::table('rt_roles')->where('portal','admin')->where('code','super_admin')->pluck('id') as $role) DB::table('rt_role_permissions')->insertOrIgnore(['role_id'=>$role,'permission_id'=>$id]);}
 }
 public function down(): void {Schema::dropIfExists('rt_wallet_topup_requests');Schema::dropIfExists('rt_bank_accounts');foreach(DB::table('rt_permissions')->whereIn('code',['wallet_topups.view','wallet_topups.manage','bank_accounts.manage'])->pluck('id') as $id){DB::table('rt_role_permissions')->where('permission_id',$id)->delete();DB::table('rt_permissions')->where('id',$id)->delete();}}
};
