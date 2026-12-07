<?php

namespace App\Services\Contact;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

final class ContactEnquiries
{
    public const STATUSES = ['new', 'in_progress', 'resolved', 'closed'];

    public function recipientConfigured(): bool
    {
        return filter_var(config('contact_enquiries.notify_to'), FILTER_VALIDATE_EMAIL) !== false;
    }

    public function submit(array $data, string $key, ?int $actor): array
    {
        $hash = hash_hmac('sha256', json_encode($data, JSON_THROW_ON_ERROR), (string) config('app.key'));
        $keyHash = hash('sha256', $key);
        return DB::transaction(function () use ($data, $hash, $keyHash, $actor): array {
            $id = (string) Str::uuid();
            $created = DB::table('rt_contact_enquiries')->insertOrIgnore($data + [
                'id' => $id, 'reference' => 'CE-' . strtoupper($id),
                'idempotency_hash' => $keyHash, 'request_hash' => $hash, 'submitted_by' => $actor,
                'status' => 'new',
                'notification_state' => $this->recipientConfigured() ? 'pending' : 'configuration_missing',
                'notification_updated_at' => now(), 'notification_next_attempt_at' => now(),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $row = DB::table('rt_contact_enquiries')->where('idempotency_hash', $keyHash)->lockForUpdate()->firstOrFail();
            abort_unless(hash_equals($row->request_hash, $hash), 409, 'Idempotency key already used for a different enquiry.');
            return ['reference' => $row->reference, 'created' => (bool) $created];
        });
    }

    public function deliverPending(): void
    {
        DB::table('rt_contact_enquiries')->where('notification_state', 'sending')
            ->where('notification_updated_at', '<', now()->subMinutes(15))
            ->update(['notification_state' => 'review', 'notification_updated_at' => now()]);
        $ids = DB::table('rt_contact_enquiries')->whereIn('notification_state', ['pending', 'configuration_missing'])
            ->where('notification_next_attempt_at', '<=', now())->orderBy('notification_next_attempt_at')
            ->limit(50)->pluck('id');
        foreach ($ids as $id) {
            $this->deliver($id);
        }
    }

    public function retryReviewed(string $id): bool
    {
        if (DB::table('rt_contact_enquiries')->where('id', $id)->where('notification_state', 'review')
            ->update(['notification_state' => 'pending', 'notification_next_attempt_at' => now(), 'notification_updated_at' => now()]) !== 1) {
            return false;
        }
        $this->deliver($id);
        return DB::table('rt_contact_enquiries')->where('id', $id)->value('notification_state') === 'sent';
    }

    private function deliver(string $id): void
    {
        $row = DB::table('rt_contact_enquiries')->where('id', $id);
        $claimed = (clone $row)->whereIn('notification_state', ['pending', 'configuration_missing'])
            ->where('notification_next_attempt_at', '<=', now())->update([
                'notification_state' => 'sending', 'notification_updated_at' => now(),
                'notification_attempts' => DB::raw('notification_attempts + 1'),
            ]);
        if ($claimed !== 1) {
            return;
        }
        $attempted = false;
        try {
            if (!$this->recipientConfigured()) {
                $state = 'configuration_missing';
            } else {
                $enquiry = $row->firstOrFail(['id', 'reference']);
                $link = route('admin.contact-enquiries.show', $enquiry->id);
                $sent = Mail::raw("A new contact enquiry is available. Reference " . $enquiry->reference . "\nReview " . $link,
                    function ($message) use (&$attempted): void {
                        $message->to(config('contact_enquiries.notify_to'))->subject('Royal Vacation | New contact enquiry');
                        $attempted = true;
                    });
                $state = $sent ? 'sent' : 'review';
            }
        } catch (Throwable $error) {
            $state = $attempted ? 'review' : 'pending';
            Log::warning('Contact enquiry notification deferred.', ['enquiry_id' => $id, 'error_type' => get_class($error)]);
        }
        $row->where('notification_state', 'sending')->update([
            'notification_state' => $state, 'notification_updated_at' => now(),
            'notification_next_attempt_at' => now()->addMinutes(5),
        ]);
    }
}
