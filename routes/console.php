<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Requires Laravel scheduler on the server (php artisan schedule:run every minute).
Schedule::command('loyalty:sync')->hourly()->withoutOverlapping();

Schedule::command('bookings:reconcile-b2b-hotels')
    ->everyMinute()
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

        $reset = \Illuminate\Support\Facades\DB::table('rt_b2b_invoice_mail_deliveries')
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

    $bookingIds = \Illuminate\Support\Facades\DB::table('rt_b2b_invoice_mail_deliveries as d')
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

// Durable database notification retry, independent of all business queues.
Artisan::command('bank-transfers:notify', function () {
    app(\App\Services\Finance\BankTransferNotices::class)->pending();
})->purpose('Retry bank transfer in-app notices without financial operations');
Schedule::command('bank-transfers:notify')->everyMinute()->withoutOverlapping(15);

Artisan::command('bank-transfers:provision {--apply}', function () {
    $invalid = false;
    foreach (config('bank_transfer.accounts') as $key => $account) {
        $valid = \App\Services\Finance\BankTransferFunding::validSwift($account['swift']);
        $this->line($key.($valid ? ': SWIFT format valid.' : ': SWIFT format invalid; business confirmation required.'));
        $invalid = $invalid || !$valid;
    }
    if (!$this->option('apply')) {
        $this->line('Preview only. No account records changed.');
        return $invalid ? 1 : 0;
    }
    \Illuminate\Support\Facades\DB::transaction(function () {
        // Serialize provisioning, preserve any account already edited through Admin.
        \Illuminate\Support\Facades\DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['bank-transfer-provision']);
        foreach (config('bank_transfer.accounts') as $key => $account) {
            $exists = \Illuminate\Support\Facades\DB::table('rt_bank_accounts')
                ->where('provision_key', $key)->orWhere(fn ($q) => $q
                    ->where('account_number', $account['account_number'])->where('currency', $account['currency']))->exists();
            if (!$exists) {
                \Illuminate\Support\Facades\DB::table('rt_bank_accounts')->insert($account + [
                    'provision_key' => $key, 'is_active' => false, 'details_confirmed' => false,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    });
    $this->line('Missing records provisioned inactive. Existing records preserved.');
})->purpose('Preview or explicitly provision inactive Royal bank accounts');
