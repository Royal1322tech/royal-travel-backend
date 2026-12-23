<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Requires Laravel scheduler on the server (php artisan schedule:run every minute).
Schedule::command('loyalty:sync')->hourly()->withoutOverlapping();

// Reference rates expire 24h after their rate time; refresh well before that.
// Skipped (with a log line) where no Open Exchange Rates app id is configured.
Schedule::command('royal:fx-sync')
    ->everySixHours()
    ->withoutOverlapping(30)
    ->runInBackground()
    ->when(function (): bool {
        $appId = config('services.open_exchange_rates.app_id');
        if (is_string($appId) && trim($appId) !== '') {
            return true;
        }
        \Illuminate\Support\Facades\Log::info('royal:fx-sync skipped: Open Exchange Rates app id is not configured.');

        return false;
    });

Schedule::command('bookings:reconcile-b2b-hotels')
    ->everyFiveSeconds()
    ->runInBackground()
    ->withoutOverlapping(15);

Schedule::command('royal:reconcile-cancellations --limit=20')
    ->everyMinute()
    ->withoutOverlapping(30);

Artisan::command('bookings:deliver-pending-invoices {--retry-reviewed=} {--verified-not-delivered}', function (\App\Services\Bookings\B2BConfirmationInvoice $invoices) {
    $reviewed = $this->option('retry-reviewed');
    if ($reviewed !== null) {
        if (!\Illuminate\Support\Str::isUuid($reviewed) || !$this->option('verified-not-delivered')) {
            $this->error('Provide a booking UUID and verify non-delivery with the mail provider before retrying.');

            return 1;
        }

        $reset = \App\Services\Bookings\Deferred\DeferredPayments::excludeUnpaid(
            \Illuminate\Support\Facades\DB::table('rt_b2b_invoice_mail_deliveries'), 'rt_b2b_invoice_mail_deliveries.booking_id')
            ->where('booking_id', $reviewed)
            ->where('state', 'review')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('rt_bookings as b')
                ->whereColumn('b.id', 'rt_b2b_invoice_mail_deliveries.booking_id')
                ->where('b.status', 'confirmed'))
            ->update(['state' => 'pending', 'updated_at' => now()]);
        if ($reset !== 1) {
            $this->error('No reviewed delivery for a confirmed booking was found.');

            return 1;
        }

        $invoices->deliver($reviewed);

        return \Illuminate\Support\Facades\DB::table('rt_b2b_invoice_mail_deliveries')
            ->where('booking_id', $reviewed)->value('state') === 'sent' ? 0 : 1;
    }

    $bookingIds = \App\Services\Bookings\Deferred\DeferredPayments::excludeUnpaid(
        \Illuminate\Support\Facades\DB::table('rt_b2b_invoice_mail_deliveries as d'), 'd.booking_id')
        ->join('rt_bookings as b', 'b.id', '=', 'd.booking_id')
        ->where('d.state', 'pending')
        ->where('b.status', 'confirmed')
        ->where('d.updated_at', '<=', now()->subMinutes(5))
        ->orderBy('d.updated_at')
        ->limit(20)
        ->pluck('d.booking_id');

    foreach ($bookingIds as $bookingId) {
        $invoices->deliver($bookingId);
    }
})->purpose('Retry confirmed booking invoices that have not reached the mail transport');

Schedule::command('bookings:deliver-pending-invoices')->everyMinute()->withoutOverlapping(15);

Artisan::command('bookings:process-deferred-payments {--limit=50} {--retry=} {--verified-not-delivered}', function () {
    if (($id = $this->option('retry')) !== null) {
        if (!\Illuminate\Support\Str::isUuid($id) || !$this->option('verified-not-delivered')) {
            $this->error('Provide an outbox event UUID and verify non-delivery with the mail provider before retrying.');

            return 1;
        }

        return app(\App\Services\Bookings\Deferred\DeferredPaymentOutbox::class)->retryReviewed($id) ? 0 : 1;
    }
    $result = app(\App\Services\Bookings\Deferred\DeferredPaymentExpiry::class)->run(max(1, min(200, (int) $this->option('limit'))));
    $this->info("Expired: {$result['expired']}; Advanced: {$result['released']}; Deferred: {$result['failed']}");
    if (\App\Services\Bookings\Deferred\DeferredPaymentOutbox::operationsMailbox() === null) {
        $this->warn('Operations mailbox (ROYAL_BOOKING_EMAIL) is not configured: alerts are kept but not sent.');
    }

    return 0;
})->purpose('Close unpaid pay later bookings at their deadline, continue their cancellation and send their notices');

// Runs regardless of the pay later gates: existing unpaid obligations must always be settled.
Schedule::command('bookings:process-deferred-payments')->everyMinute()->withoutOverlapping(15);

Schedule::command('auth:clear-resets b2b_recovery')->daily()->withoutOverlapping();

Artisan::command('bookings:follow-up-special-requests {--retry=} {--verified-not-delivered}', function () {
    $service = app(\App\Services\Bookings\BookingSpecialRequests::class);
    if (($id = $this->option('retry')) !== null) {
        if (!\Illuminate\Support\Str::isUuid($id) || !$this->option('verified-not-delivered')) {
            $this->error('Verify non-delivery before retrying an ambiguous mail result.');
            return 1;
        }
        return $service->retryReviewed($id) ? 0 : 1;
    }
    $service->recoverAndNotify();
})->purpose('Recover new special request follow-ups and notify Royal Operations');
Schedule::command('bookings:follow-up-special-requests')->everyMinute()->withoutOverlapping(15);

Artisan::command('contact-enquiries:notify {--retry=} {--verified-not-delivered}', function () {
    $service = app(\App\Services\Contact\ContactEnquiries::class);
    if (($id = $this->option('retry')) !== null) {
        if (!\Illuminate\Support\Str::isUuid($id) || !$this->option('verified-not-delivered')) {
            $this->error('Verify non-delivery before retrying an ambiguous notification.');
            return 1;
        }
        return $service->retryReviewed($id) ? 0 : 1;
    }
    $service->deliverPending();
})->purpose('Deliver stored Royal contact enquiry notifications');
Schedule::command('contact-enquiries:notify')->everyMinute()->withoutOverlapping(15);

Artisan::command('offline-deals:deliver {--retry=} {--verified-not-delivered}', function () {
    $service=app(\App\Services\Offline\OfflineDelivery::class);
    if (($id=$this->option('retry')) !== null) {
        if (!\Illuminate\Support\Str::isUuid($id) || !$this->option('verified-not-delivered')) {
            $this->error('Verify non-delivery before retrying an ambiguous mail result.');return 1;
        }
        \Illuminate\Support\Facades\DB::table('rt_offline_events')->where('id',$id)->where('delivery_state','review')
            ->whereNull('delivered_at')->update(['delivery_state'=>'pending','retry_at'=>null]);
        $service->deliver($id);return 0;
    }
    $service->pending();
})->purpose('Deliver new offline deal workflow notifications and settle approved refunds');
Schedule::command('offline-deals:deliver')->everyMinute()->withoutOverlapping(15);

Artisan::command('hotels:sync-etg-content', function (\App\Services\Hotels\EtgContentSync $sync) {
    $this->info($sync->run());
})->purpose('Synchronize scoped ETG static hotel content offline');

if (config('etg_content.enabled') && filled(config('etg_content.cron'))) {
    Schedule::command('hotels:sync-etg-content')->cron(config('etg_content.cron'))->timezone('UTC');
}

Schedule::call(function () {
    if (config('booking_amendments.enabled')) {
        app(\App\Services\Bookings\BookingAmendments::class)->expire();
    }
})->name('booking-amendments-expire')->everyMinute()->withoutOverlapping();
