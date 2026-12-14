<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class OfflineCatalogAccessTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('royal_test', DB::connection()->getDatabaseName());
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->withoutVite();
    }

    private function admin(string $role): User
    {
        $user=User::factory()->create(['must_change_password'=>false]);
        DB::table('rt_admin_access')->insert(['user_id'=>$user->id,'is_enabled'=>true]);
        DB::table('rt_user_roles')->insert(['user_id'=>$user->id,'company_id'=>null,'role_id'=>$role]);
        $this->actingAs($user)->withSession(['auth_portal'=>'admin']);
        return $user;
    }

    public function test_super_admin_has_catalog_access_navigation_and_validation_without_creating_hotels(): void
    {
        $role=DB::table('rt_roles')->where('portal','admin')->where('code','super_admin')->value('id');
        $this->admin($role);
        $this->get('/admin/offline-deals')->assertOk()->assertSee('href="'.route('admin.offline.index').'"',false);
        $before=DB::table('rt_hotels')->count();
        $this->postJson('/admin/offline-deals/property',[])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->assertSame($before,DB::table('rt_hotels')->count());
        $this->withSession(['auth_portal'=>'b2b'])->get('/admin/offline-deals')->assertForbidden();
    }

    public function test_staff_without_catalog_grants_cannot_read_or_manage_and_link_is_hidden(): void
    {
        $role=(string)Str::uuid();
        DB::table('rt_roles')->insert(['id'=>$role,'portal'=>'admin','code'=>'offline_test_staff','description'=>'Isolated staff']);
        DB::table('rt_role_permissions')->insert(['role_id'=>$role,'permission_id'=>DB::table('rt_permissions')->where('code','bookings.view')->value('id')]);
        $this->admin($role);
        $this->get('/admin/offline-deals')->assertForbidden();
        $this->postJson('/admin/offline-deals/property',[])->assertForbidden();
        $this->get('/admin/offline-bookings')->assertOk()->assertSee('href="'.route('admin.offline-bookings.index').'"',false)
            ->assertDontSee('href="'.route('admin.offline.index').'"',false);
    }

    public function test_existing_role_repair_is_idempotent_and_preserves_every_other_grant(): void
    {
        $role=DB::table('rt_roles')->where('portal','admin')->where('code','super_admin')->value('id');
        $ids=DB::table('rt_permissions')->whereIn('code',['offline_deals.view','offline_deals.manage'])->pluck('id');
        DB::table('rt_role_permissions')->where('role_id',$role)->whereIn('permission_id',$ids)->delete();
        $before=DB::table('rt_role_permissions')->orderBy('role_id')->orderBy('permission_id')->get()->toJson();
        $migration=require database_path('migrations/2026_12_13_130000_grant_offline_catalog_to_super_admin.php');
        $migration->up();$migration->up();
        $this->assertSame(2,DB::table('rt_role_permissions')->where('role_id',$role)->whereIn('permission_id',$ids)->count());
        $after=DB::table('rt_role_permissions')->where(fn($q)=>$q->where('role_id','!=',$role)->orWhereNotIn('permission_id',$ids))->orderBy('role_id')->orderBy('permission_id')->get()->toJson();
        $this->assertSame($before,$after);
        $this->assertSame(0,DB::table('rt_role_permissions as rp')->join('rt_roles as r','r.id','=','rp.role_id')->where('r.portal','b2b')->whereIn('rp.permission_id',$ids)->count());
        $migration->down();
        $this->assertSame(2,DB::table('rt_role_permissions')->where('role_id',$role)->whereIn('permission_id',$ids)->count());
    }
}
