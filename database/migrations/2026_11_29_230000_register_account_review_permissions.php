<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
 public function up(): void { foreach(['account_review.view','account_review.finance'] as $code){DB::table('rt_permissions')->insertOrIgnore(['code'=>$code,'description'=>$code]);$id=DB::table('rt_permissions')->where('code',$code)->value('id');foreach(DB::table('rt_roles')->where('portal','admin')->where('code','super_admin')->pluck('id') as $role)DB::table('rt_role_permissions')->insertOrIgnore(['role_id'=>$role,'permission_id'=>$id]);} }
 public function down(): void { /* Preserve existing role grants. */ }
};
