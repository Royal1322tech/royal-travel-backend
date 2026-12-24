<?php
namespace Tests\Feature\Transportation;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{DB,Http};
use Tests\TestCase;

final class CommercialAdminTest extends TestCase
{
    use DatabaseTransactions;
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('royal_test',DB::connection()->getDatabaseName());
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->withoutVite();
        Http::preventStrayRequests();
    }
    private function admin(): User
    {
        $user=User::factory()->create(['must_change_password'=>false]);
        DB::table('rt_admin_access')->insert(['user_id'=>$user->id,'is_enabled'=>true]);
        DB::table('rt_user_roles')->insert(['user_id'=>$user->id,'company_id'=>null,'role_id'=>DB::table('rt_roles')->where('code','super_admin')->where('portal','admin')->value('id')]);
        $this->actingAs($user)->withSession(['auth_portal'=>'admin']);
        return $user;
    }
    public function test_admin_indices_are_separate_and_setting_updates_are_persisted(): void
    {
        $this->admin();
        $this->get('/admin/transportation/chauffeur-service')->assertOk()->assertSee('Chauffeur Service');
        $this->get('/admin/transportation/book-your-car')->assertOk()->assertSee('Book Your Car');
        $this->get('/admin/transportation/commercial-settings')->assertOk()->assertSee('Minimum advance booking');
        $this->post('/admin/transportation/commercial-settings',['rental_lead_hours'=>12,'chauffeur_lead_hours'=>24,'buffer_minutes'=>20,'hold_minutes'=>30])->assertRedirect();
        $this->assertDatabaseHas('rt_transport_commercial_settings',['id'=>1,'rental_lead_minutes'=>720,'chauffeur_lead_minutes'=>1440]);
    }
    public function test_guest_or_unprivileged_user_cannot_change_commercial_settings(): void
    {
        $this->get('/admin/transportation/commercial-settings')->assertRedirect();
        $user=User::factory()->create();
        $this->actingAs($user)->withSession(['auth_portal'=>'admin']);
        $this->post('/admin/transportation/commercial-settings',['rental_lead_hours'=>0,'chauffeur_lead_hours'=>0])->assertForbidden();
    }
}
