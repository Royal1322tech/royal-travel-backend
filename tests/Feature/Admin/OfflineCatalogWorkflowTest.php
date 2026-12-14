<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class OfflineCatalogWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('royal_test', DB::connection()->getDatabaseName());
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->withoutVite();
        Http::preventStrayRequests();
        $admin = User::factory()->create(['must_change_password' => false]);
        DB::table('rt_admin_access')->insert(['user_id' => $admin->id, 'is_enabled' => true]);
        DB::table('rt_user_roles')->insert(['user_id' => $admin->id, 'company_id' => null,
            'role_id' => DB::table('rt_roles')->where('portal', 'admin')->where('code', 'super_admin')->value('id')]);
        $this->actingAs($admin)->withSession(['auth_portal' => 'admin']);
    }

    private function property(string $name = 'Synthetic Hotel'): string
    {
        $response = $this->from('/admin/offline-deals')->post('/admin/offline-deals/property', [
            '_form' => 'property', 'id' => '', 'name' => $name, 'kind' => 'apartment', 'address' => 'Synthetic Dubai',
            'latitude' => '25.2', 'longitude' => '55.3', 'timezone' => 'Asia/Dubai', 'stars' => 4, 'published' => '0',
        ])->assertSessionHasNoErrors()->assertRedirect();
        parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);

        return $query['property'];
    }

    public function test_unpublished_property_is_persisted_selected_manageable_and_not_duplicated_on_edit(): void
    {
        $property = $this->property();
        $this->assertDatabaseHas('rt_offline_properties', ['id' => $property, 'published' => false]);
        $this->get('/admin/offline-deals?property='.$property)->assertOk()->assertSee('Edit / Manage Synthetic Hotel')
            ->assertSee('Unpublished')->assertSee('name="property_id"><option value="'.$property.'" selected', false)
            ->assertSee('value="apartment" selected', false)->assertDontSee('Existing property UUID');
        $this->post('/admin/offline-deals/property', ['id' => $property, 'name' => 'Edited Hotel', 'kind' => 'hotel', 'address' => 'Edited address',
            'latitude' => 25.2, 'longitude' => 55.3, 'timezone' => 'Asia/Dubai', 'stars' => 5, 'published' => 1])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(1, DB::table('rt_offline_properties')->count());
        $this->get('/admin/offline-deals?property='.$property)->assertOk()->assertSee('Edited Hotel')->assertSee('value="hotel" selected', false);
        Http::assertNothingSent();
    }

    public function test_validation_retains_only_failed_form_values_and_does_not_create_a_property(): void
    {
        $property = $this->property();
        $this->from('/admin/offline-deals?property='.$property)->post('/admin/offline-deals/room', [
            '_form' => 'room', 'property_id' => $property, 'name' => '<script>Room</script>', 'max_adults' => 0, 'max_children' => 0, 'max_child_age' => 17,
        ])->assertSessionHasErrors('max_adults')->assertRedirect();
        $html = $this->get('/admin/offline-deals?property='.$property)->assertOk()->assertSee('Not saved.')
            ->assertSee('&lt;script&gt;Room&lt;/script&gt;', false)->assertDontSee('<script>Room</script>', false)->getContent();
        preg_match('/<form[^>]*id="property-form".*?<\/form>/s', $html, $propertyForm);
        $this->assertStringContainsString('value="Synthetic Hotel"', $propertyForm[0]);
        $this->assertStringNotContainsString('value="&lt;script&gt;Room', $propertyForm[0]);
        $this->assertSame(0, DB::table('rt_offline_rooms')->count());
        $this->from('/admin/offline-deals')->post('/admin/offline-deals/property', [
            '_form' => 'property', 'name' => 'Invalid timezone hotel', 'kind' => 'apartment', 'address' => 'Dubai', 'latitude' => 25.2,
            'longitude' => 55.3, 'timezone' => 'Dubai', 'stars' => 4, 'published' => 1,
        ])->assertSessionHasErrors('timezone');
        $this->get('/admin/offline-deals')->assertOk()->assertSee('value="apartment" selected', false)
            ->assertSee('value="Dubai"', false)->assertSee('value="1" selected', false);
        $this->assertSame(1, DB::table('rt_offline_properties')->count());
    }

    public function test_linked_room_offer_calendar_and_private_photo_round_trip_without_manual_ids(): void
    {
        $property = $this->property();
        $r = $this->post('/admin/offline-deals/room', ['property_id' => $property, 'name' => 'Suite', 'max_adults' => 2, 'max_children' => 1, 'max_child_age' => 12])->assertSessionHasNoErrors()->assertRedirect();
        parse_str(parse_url($r->headers->get('Location'), PHP_URL_QUERY), $query);
        $room = $query['room'];
        $this->get('/admin/offline-deals?room='.$room)->assertOk()->assertSee('value="'.$room.'" selected', false)->assertSee('Managing: Synthetic Hotel');
        $o = $this->post('/admin/offline-deals/offer', ['room_id' => $room, 'board' => 'breakfast', 'sell_from' => now()->toDateString(), 'sell_to' => now()->addMonth()->toDateString(),
            'stay_from' => now()->addDays(10)->toDateString(), 'stay_to' => now()->addDays(20)->toDateString(), 'published' => 1, 'all_companies' => 1, 'empty_tiers' => 1,
            'policy' => ['public_terms' => 'Verified public terms']])->assertSessionHasNoErrors()->assertRedirect();
        parse_str(parse_url($o->headers->get('Location'), PHP_URL_QUERY), $query);
        $offer = $query['offer'];
        $this->get('/admin/offline-deals?offer='.$offer)->assertOk()->assertSee('value="breakfast" selected', false)->assertSee('Edit Suite');
        $day = ['offer_id' => $offer, 'date' => now()->addDays(10)->toDateString(), 'net_cents' => 5000, 'remaining' => 2, 'reason' => 'Test allotment'];
        $this->post('/admin/offline-deals/calendar', $day)->assertSessionHasNoErrors()->assertRedirect();
        $this->get('/admin/offline-deals?offer='.$offer.'&date='.$day['date'])->assertOk()->assertSee('name="expected_remaining" value="2"', false)->assertSee('value="5000"', false);
        $this->post('/admin/offline-deals/calendar', array_replace($day, ['remaining' => 3, 'expected_remaining' => 2]))->assertSessionHasNoErrors()->assertRedirect();
        $this->postJson('/admin/offline-deals/calendar', array_replace($day, ['expected_remaining' => 2]))->assertConflict();
        $this->from('/admin/offline-deals?offer='.$offer)->post('/admin/offline-deals/calendar', array_replace($day, ['_form' => 'calendar', 'expected_remaining' => 2]))->assertRedirect()->assertSessionHasErrors('calendar');
        $this->get('/admin/offline-deals?offer='.$offer)->assertOk()->assertSee('Load the date below');
        session()->forget(['errors', '_old_input']);
        $this->assertDatabaseHas('rt_offline_inventory', ['room_id' => $room, 'remaining' => 3]);
        $second = (array) DB::table('rt_offline_offers')->where('id', $offer)->first();
        $second['id'] = null;
        $second['board'] = 'nomeal';
        $second['company_ids'] = [];
        $response = $this->post('/admin/offline-deals/offer', $second)->assertSessionHasNoErrors()->assertRedirect();
        parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $secondQuery);
        $this->get('/admin/offline-deals?offer='.$secondQuery['offer'].'&date='.$day['date'])->assertOk()
            ->assertSee('name="expected_remaining" value="3"', false);
        $this->post('/admin/offline-deals/calendar', array_replace($day, ['offer_id' => $secondQuery['offer'], 'net_cents' => 4000, 'remaining' => 3, 'expected_remaining' => 3]))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(1, DB::table('rt_offline_inventory')->where('room_id', $room)->count());
        $this->assertDatabaseHas('rt_offline_prices', ['offer_id' => $secondQuery['offer'], 'net_cents' => 4000]);

        Storage::fake('local');
        $this->post('/admin/offline-deals/upload', ['property_id' => $property, 'photo' => UploadedFile::fake()->image('hotel.png', 160, 100)])->assertSessionHasNoErrors()->assertRedirect();
        $photo = DB::table('rt_offline_photos')->where('property_id', $property)->first();
        $this->get('/admin/offline-deals/photos/'.$photo->id)->assertOk()->assertHeader('Content-Type', 'image/png');
        Storage::disk('local')->assertExists($photo->path);
        $this->get('/admin/offline-deals?property='.$property)->assertOk()->assertSee('Synthetic Hotel photo');
        $this->assertDatabaseHas('rt_admin_audit_logs', ['action' => 'offline.calendar.saved']);
        Http::assertNothingSent();
    }

    public function test_selected_audience_validation_returns_to_form_with_values(): void
    {
        $property = $this->property();
        $this->post('/admin/offline-deals/room', ['property_id' => $property, 'name' => 'Suite', 'max_adults' => 2, 'max_children' => 0, 'max_child_age' => 17])->assertRedirect();
        $room = DB::table('rt_offline_rooms')->where('property_id', $property)->value('id');
        $this->from('/admin/offline-deals?room='.$room)->post('/admin/offline-deals/offer', [
            '_form' => 'offer', 'room_id' => $room, 'board' => 'halfboard', 'sell_from' => now()->toDateString(), 'sell_to' => now()->addMonth()->toDateString(),
            'stay_from' => now()->addDays(10)->toDateString(), 'stay_to' => now()->addDays(20)->toDateString(), 'published' => 1, 'all_companies' => 0,
            'company_ids' => [], 'empty_tiers' => 1, 'policy' => ['public_terms' => 'Preserved public terms'],
        ])->assertRedirect()->assertSessionHasErrors('company_ids');
        $this->get('/admin/offline-deals?room='.$room)->assertOk()->assertSee('Not saved.')
            ->assertSee('value="halfboard" selected', false)->assertSee('Preserved public terms');
        $this->assertSame(0, DB::table('rt_offline_offers')->count());
    }

    public function test_manage_context_cannot_mix_properties_and_read_only_role_cannot_write(): void
    {
        $one = $this->property('One');
        $two = $this->property('Two');
        $this->post('/admin/offline-deals/room', ['property_id' => $one, 'name' => 'Suite', 'max_adults' => 2, 'max_children' => 0, 'max_child_age' => 17])->assertRedirect();
        $room = DB::table('rt_offline_rooms')->where('property_id', $one)->value('id');
        $this->get('/admin/offline-deals?property='.$two.'&room='.$room)->assertNotFound();
        $this->get('/admin/offline-deals?property='.$two)->assertOk()->assertDontSee('Edit Suite');
        $role = DB::table('rt_roles')->where('portal', 'admin')->where('code', 'super_admin')->value('id');
        DB::table('rt_role_permissions')->where('role_id', $role)->where('permission_id', DB::table('rt_permissions')->where('code', 'offline_deals.manage')->value('id'))->delete();
        $this->get('/admin/offline-deals?property='.$one)->assertOk()->assertDontSee('Save Hotel / Apartment')->assertDontSee('Save room type');
        $this->post('/admin/offline-deals/property', [])->assertForbidden();
    }
}
