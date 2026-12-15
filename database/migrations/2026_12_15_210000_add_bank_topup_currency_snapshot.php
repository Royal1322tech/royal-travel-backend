<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
 public function up(): void {
  Schema::table('rt_wallet_topup_requests', function(Blueprint $t) {
   $t->unsignedBigInteger('wallet_credit_cents')->nullable();
   $t->decimal('exchange_rate',24,12)->nullable();
  });
  DB::table('rt_wallet_topup_requests')->where('currency','USD')->update(['wallet_credit_cents'=>DB::raw('amount_cents'),'exchange_rate'=>1]);
 }
 public function down(): void {
  if (DB::table('rt_wallet_topup_requests')->where('currency','!=','USD')->exists()) throw new \RuntimeException('Cannot remove non-USD transfer snapshots.');
  Schema::table('rt_wallet_topup_requests',fn(Blueprint $t)=>$t->dropColumn(['wallet_credit_cents','exchange_rate']));
 }
};
