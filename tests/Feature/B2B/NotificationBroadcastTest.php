<?php

namespace Tests\Feature\B2B;

use App\Events\B2BNotificationChanged;
use App\Models\User;
use App\Modules\Operations\Models\B2BNotification;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class NotificationBroadcastTest extends TestCase
{
    use DatabaseTransactions;

    public function test_notification_refresh_contract_is_private_and_queued_after_commit(): void
    {
        $company = (string) Str::uuid();
        $event = new B2BNotificationChanged($company, 17);

        $this->assertInstanceOf(ShouldDispatchAfterCommit::class, $event);
        $this->assertSame('broadcasts', $event->broadcastQueue());
        $this->assertSame(["private-b2b.company.$company.user.17"], array_map('strval', $event->broadcastOn()));
        $this->assertSame('notification.changed', $event->broadcastAs());
        $this->assertSame(['refresh_notifications' => true], $event->broadcastWith());
    }

    public function test_scoped_rest_and_subscription_authorization_work_without_a_websocket_server(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'fixture',
            'broadcasting.connections.reverb.secret' => Str::random(48),
            'broadcasting.connections.reverb.app_id' => 'fixture',
            'broadcasting.connections.reverb.options.host' => '127.0.0.1',
        ]);

        // Earlier tests may have resolved the null broadcaster before this config override.
        app(\Illuminate\Contracts\Broadcasting\Factory::class)->forgetDrivers();
        app()->forgetInstance(\Illuminate\Contracts\Broadcasting\Broadcaster::class);
        require base_path("routes/channels.php");

        $company = (string) Str::uuid();
        $user = User::factory()->create(['must_change_password' => false]);
        DB::table('rt_companies')->insert(['id' => $company, 'legal_name' => 'Fixture', 'status' => 'approved']);
        DB::table('rt_company_memberships')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $user->id, 'company_id' => $company,
            'role_code' => 'company_admin', 'status' => 'active', 'approved_at' => now(), 'approved_by' => $user->id,
        ]);
        $notice = B2BNotification::create([
            'company_id' => $company, 'user_id' => $user->id, 'type' => 'fixture',
            'title_en' => 'Fixture', 'title_ar' => 'اختبار', 'body_en' => 'Body', 'body_ar' => 'نص',
        ]);
        $auth = '/api/v1/broadcasting/auth';
        $request = ['channel_name' => "private-b2b.company.$company.user.{$user->id}", 'socket_id' => '123.456'];
        $this->postJson($auth, $request)->assertUnauthorized();

        $this->withToken($user->createToken('fixture', ['b2b:access', "company:$company"])->plainTextToken);
        $this->getJson('/api/v1/b2b/notifications')->assertOk()
            ->assertJsonPath('data.0.id', $notice->id)->assertJsonPath('data.0.data', []);
        $this->postJson($auth, $request)->assertOk()->assertJsonStructure(['auth']);

        $request['channel_name'] = 'private-b2b.company.'.Str::uuid().'.user.'.$user->id;
        $this->postJson($auth, $request)->assertForbidden();
        $request['channel_name'] = "private-b2b.company.$company.user.".($user->id + 1);
        $this->postJson($auth, $request)->assertForbidden();
    }
}
