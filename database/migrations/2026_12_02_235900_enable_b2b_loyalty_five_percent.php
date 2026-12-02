<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
 public function up(): void {
  DB::transaction(function () {
   DB::select('SELECT pg_advisory_xact_lock(?)', [1932401]);
   $q = DB::table('rt_loyalty_rules')->whereNull('company_id')->where('currency','USD');
   $values = ['points_per_100'=>5,'enabled'=>true,'effective_from'=>now(),'updated_at'=>now()];
   if ($q->exists()) $q->update($values);
   else DB::table('rt_loyalty_rules')->insert($values + ['company_id'=>null,'currency'=>'USD']);
  });
 }
 public function down(): void { throw new RuntimeException('Do not roll back loyalty rules automatically.'); }
};
