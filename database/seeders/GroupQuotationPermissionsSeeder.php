<?php
namespace Database\Seeders;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
class GroupQuotationPermissionsSeeder extends Seeder {
 public function run():void { DB::transaction(function(){
  $role=DB::table('rt_roles')->where('code','super_admin')->where('portal','admin')->value('id');
  if(!$role) throw new \RuntimeException('Super admin role missing');
  foreach(['group_quotations.view','group_quotations.manage'] as $code){
   DB::table('rt_permissions')->insertOrIgnore(['code'=>$code,'description'=>$code]);
   DB::table('rt_role_permissions')->updateOrInsert(['role_id'=>$role,'permission_id'=>DB::table('rt_permissions')->where('code',$code)->value('id')],[]);
  }
 }); }
}
