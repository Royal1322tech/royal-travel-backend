<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Contact\ContactEnquiries;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Support\B2BBookingApiFixtures;
use Tests\TestCase;

final class ContactEnquiriesTest extends TestCase
{
    use DatabaseTransactions, B2BBookingApiFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpB2BFixtures();
        $this->withoutVite();
        config(['mail.default' => 'array', 'mail.from.address' => 'royal@example.test', 'contact_enquiries.notify_to' => 'ops@example.test']);
    }

    private function body(array $overrides = []): array
    {
        return $overrides + ['name' => 'Synthetic Visitor', 'email' => 'visitor@example.test',
            'subject' => 'Synthetic enquiry', 'message' => 'Synthetic test message only.'];
    }

    private function submit(array $overrides = [], ?string $key = null)
    {
        return $this->withHeader('Idempotency-Key', $key ?? 'contact-' . Str::random(24))
            ->postJson('/api/v1/contact-enquiries', $this->body($overrides));
    }

    private function staff(bool $manage = true, bool $view = true): User
    {
        $user = User::factory()->create();
        DB::table('rt_admin_access')->insert(['user_id' => $user->id, 'is_enabled' => true]);
        $role = (string) Str::uuid();
        DB::table('rt_roles')->insert(['id' => $role, 'code' => 'contact_' . Str::random(10), 'portal' => 'admin']);
        DB::table('rt_user_roles')->insert(['user_id' => $user->id, 'role_id' => $role]);
        foreach (array_filter([$view ? 'contact_enquiries.view' : null, $manage ? 'contact_enquiries.manage' : null]) as $code) {
            DB::table('rt_role_permissions')->insert(['role_id' => $role, 'permission_id' =>
                DB::table('rt_permissions')->where('code', $code)->value('id')]);
        }
        return $user;
    }

    public function test_guest_storage_replay_and_new_enquiry_with_same_content(): void
    {
        $key = 'same-key-' . Str::random(24);
        $reference = $this->submit([], $key)->assertCreated()->assertJsonPath('status', 'received')->json('reference');
        $this->submit([], $key)->assertOk()->assertJsonPath('reference', $reference);
        $this->submit(['subject' => 'Different subject'], $key)->assertConflict();
        $other = $this->submit()->assertCreated()->json('reference');
        $this->assertNotSame($reference, $other);
        $this->assertSame(2, DB::table('rt_contact_enquiries')->count());
        $this->assertDatabaseHas('rt_contact_enquiries', ['reference' => $reference, 'status' => 'new', 'submitted_by' => null]);
        $this->assertCount(0, Mail::mailer()->getSymfonyTransport()->messages());
    }

    public function test_signed_in_user_can_submit_without_an_invented_company_association(): void
    {
        $user = User::factory()->create();
        $this->withToken($user->createToken('contact-test')->plainTextToken);
        $reference = $this->submit(['company' => 'Free-text visitor company', 'country' => 'eg', 'phone' => '+201000000001'])
            ->assertCreated()->json('reference');
        $this->assertDatabaseHas('rt_contact_enquiries', ['reference' => $reference, 'submitted_by' => $user->id,
            'company' => 'Free-text visitor company', 'country' => 'EG']);
    }

    public function test_validation_and_header_limits(): void
    {
        $this->submit(['email' => 'invalid', 'name' => 'x', 'message' => 'short', 'subject' => 'x', 'country' => 'Egypt', 'phone' => ['bad']])
            ->assertUnprocessable()->assertJsonValidationErrors(['email', 'name', 'message', 'subject', 'country', 'phone']);
        $this->submit(['message' => str_repeat('a', 2001), 'company' => str_repeat('a', 161)])
            ->assertUnprocessable()->assertJsonValidationErrors(['message', 'company']);
        $this->submit([], 'short')->assertUnprocessable()->assertJsonValidationErrors('idempotency_key');
        $this->assertSame(0, DB::table('rt_contact_enquiries')->count());
    }

    public function test_rate_limit_has_retry_after_and_does_not_store_rejected_request(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->submit()->assertCreated();
        }
        $this->withHeader('Origin', config('cors.allowed_origins')[0]);
        $this->submit()->assertStatus(429)->assertHeader('Retry-After')
            ->assertHeader('Access-Control-Expose-Headers', 'Retry-After');
        $this->assertSame(5, DB::table('rt_contact_enquiries')->count());
    }

    public function test_public_records_are_unavailable_and_admin_permissions_are_enforced(): void
    {
        $reference = $this->submit()->assertCreated()->json('reference');
        $id = DB::table('rt_contact_enquiries')->where('reference', $reference)->value('id');
        $this->getJson('/api/v1/contact-enquiries/' . $id)->assertNotFound();
        $this->getJson(route('admin.contact-enquiries.show', $id))->assertUnauthorized();
        $unrelated = $this->staff(false, false);
        $this->withSession(['auth_portal' => 'admin'])->actingAs($unrelated, 'web')
            ->get(route('admin.contact-enquiries.index'))->assertForbidden();
        $viewer = $this->staff(false);
        $this->actingAs($viewer, 'web')->get(route('admin.contact-enquiries.show', $id))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->post(route('admin.contact-enquiries.update', $id), ['status' => 'closed'])->assertForbidden();
    }

    public function test_admin_assignment_notes_status_audit_search_and_safe_rendering(): void
    {
        $text = '<script>alert("synthetic")</script>';
        $reference = $this->submit(['subject' => $text, 'message' => $text])->assertCreated()->json('reference');
        $id = DB::table('rt_contact_enquiries')->where('reference', $reference)->value('id');
        $manager = $this->staff();
        $assignee = $this->staff();
        $viewer = $this->staff(false);
        $this->withSession(['auth_portal' => 'admin'])->actingAs($manager, 'web');
        $url = route('admin.contact-enquiries.update', $id);
        $this->post($url, ['assigned_to' => $viewer->id])->assertSessionHasErrors('assigned_to');
        $this->post($url, ['status' => 'in_progress', 'assigned_to' => $assignee->id, 'note' => $text])->assertRedirect();
        $this->assertDatabaseHas('rt_contact_enquiries', ['id' => $id, 'status' => 'in_progress', 'assigned_to' => $assignee->id]);
        $this->assertDatabaseHas('rt_contact_enquiry_notes', ['enquiry_id' => $id, 'actor_id' => $manager->id, 'note' => $text]);
        $audit = DB::table('rt_audit_events')->where('entity_id', $id)->firstOrFail();
        $this->assertSame($manager->id, $audit->actor_user_id);
        $this->assertStringNotContainsString('synthetic', $audit->metadata);
        $this->get(route('admin.contact-enquiries.index', ['search' => $reference, 'status' => 'in_progress']))->assertOk()->assertSee($reference);
        $page = $this->get(route('admin.contact-enquiries.show', $id))->assertOk()->assertSee('Internal notes');
        $this->assertStringNotContainsString($text, $page->getContent());
        $this->assertStringContainsString('&lt;script&gt;', $page->getContent());
        $this->post($url, ['status' => 'closed', 'assigned_to' => null])->assertRedirect();
        $this->assertDatabaseHas('rt_contact_enquiries', ['id' => $id, 'status' => 'closed', 'assigned_to' => null]);
        $this->assertCount(0, Mail::mailer()->getSymfonyTransport()->messages());
    }

    public function test_missing_recipient_is_flagged_and_can_recover_without_losing_storage(): void
    {
        config(['contact_enquiries.notify_to' => null]);
        $reference = $this->submit()->assertCreated()->json('reference');
        $service = app(ContactEnquiries::class);
        $service->deliverPending();
        $this->assertDatabaseHas('rt_contact_enquiries', ['reference' => $reference, 'notification_state' => 'configuration_missing']);
        $admin = $this->staff();
        $this->withSession(['auth_portal' => 'admin'])->actingAs($admin, 'web')
            ->get(route('admin.contact-enquiries.index'))->assertOk()->assertSee('CONTACT_ENQUIRIES_NOTIFY_TO');
        config(['contact_enquiries.notify_to' => 'ops@example.test']);
        $this->travel(6)->minutes();
        $service->deliverPending();
        $service->deliverPending();
        $this->assertDatabaseHas('rt_contact_enquiries', ['reference' => $reference, 'notification_state' => 'sent']);
        $messages = Mail::mailer()->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $message = $messages->first()->getOriginalMessage();
        $this->assertSame('ops@example.test', $message->getTo()[0]->getAddress());
        $this->assertStringContainsString($reference, $message->getTextBody());
        $this->assertStringNotContainsString('visitor@example.test', $message->getTextBody());
        $this->assertStringNotContainsString('Synthetic test message', $message->getTextBody());
    }

    public function test_ambiguous_result_requires_review_before_explicit_retry(): void
    {
        $reference = $this->submit()->assertCreated()->json('reference');
        $service = app(ContactEnquiries::class);
        config(['contact_enquiries.notify_to' => 'ops@example.test']);
        $throwBefore = true;
        Event::listen(\Illuminate\Mail\Events\MessageSending::class, function () use (&$throwBefore) {
            if ($throwBefore) throw new \RuntimeException('Synthetic transport ambiguity');
        });
        $service->deliverPending();
        // Mail construction has started, so the conservative outcome is review.
        $this->assertDatabaseHas('rt_contact_enquiries', ['reference' => $reference, 'notification_state' => 'review']);
        $service->deliverPending();
        $this->assertCount(0, Mail::mailer()->getSymfonyTransport()->messages());
        $id = DB::table('rt_contact_enquiries')->where('reference', $reference)->value('id');
        $this->artisan('contact-enquiries:notify', ['--retry' => $id])->assertFailed();
        $throwBefore = false;
        $this->artisan('contact-enquiries:notify', ['--retry' => $id, '--verified-not-delivered' => true])->assertSuccessful();
        $service->deliverPending();
        $this->assertCount(1, Mail::mailer()->getSymfonyTransport()->messages());
        $this->assertSame(1, DB::table('rt_contact_enquiries')->count());
    }

    public function test_pretransport_failure_retries_without_another_submission(): void
    {
        $reference = $this->submit()->assertCreated()->json('reference');
        $manager = Mail::getFacadeRoot();
        Mail::shouldReceive('raw')->once()->andThrow(new \RuntimeException('Synthetic pretransport construction failure'));
        $service = app(ContactEnquiries::class);
        $service->deliverPending();
        $this->assertDatabaseHas('rt_contact_enquiries', ['reference' => $reference, 'notification_state' => 'pending']);
        Mail::swap($manager);
        $this->travel(6)->minutes();
        $service->deliverPending();
        $service->deliverPending();
        $this->assertDatabaseHas('rt_contact_enquiries', ['reference' => $reference, 'notification_state' => 'sent']);
        $this->assertCount(1, Mail::mailer()->getSymfonyTransport()->messages());
        $this->assertSame(1, DB::table('rt_contact_enquiries')->count());
    }

    public function test_storage_failure_returns_service_unavailable_and_same_key_can_recover(): void
    {
        $connection = DB::getFacadeRoot();
        DB::shouldReceive('transaction')->once()->andThrow(new \RuntimeException('Synthetic storage outage'));
        $key = 'outage-' . Str::random(24);
        $this->submit([], $key)->assertStatus(503)->assertJsonMissingPath('reference');
        DB::swap($connection);
        $this->assertSame(0, DB::table('rt_contact_enquiries')->count());
        $this->submit([], $key)->assertCreated();
        $this->assertSame(1, DB::table('rt_contact_enquiries')->count());
    }

    public function test_stale_send_claim_is_reviewed_without_resending(): void
    {
        $reference = $this->submit()->assertCreated()->json('reference');
        DB::table('rt_contact_enquiries')->where('reference', $reference)
            ->update(['notification_state' => 'sending', 'notification_updated_at' => now()->subMinutes(16)]);
        app(ContactEnquiries::class)->deliverPending();
        $this->assertDatabaseHas('rt_contact_enquiries', ['reference' => $reference, 'notification_state' => 'review']);
        $this->assertCount(0, Mail::mailer()->getSymfonyTransport()->messages());
    }
}
