<?php

namespace App\Console\Commands;

use App\Services\Bookings\BookingCancellationService;
use App\Services\Bookings\CancellationActivity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class ReconcileBookingCancellations extends Command
{
    protected $signature = 'royal:reconcile-cancellations {--limit=50} {--retry-mail=} {--verified-not-delivered}';
    protected $description = 'Check sandbox cancellations, settle approved refunds and deliver notifications';

    public function handle(BookingCancellationService $service, CancellationActivity $activity): int
    {
        if (config('services.ratehawk.environment') !== 'sandbox' || !config('services.ratehawk.allow_sandbox_finish')) {
            return self::SUCCESS;
        }
        if (($id = $this->option('retry-mail')) !== null) {
            $id = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false || !$this->option('verified-not-delivered')) {
                $this->error('Provide an event ID and verify non-delivery with the mail provider before retrying.');

                return self::FAILURE;
            }

            return $activity->retryReviewed($id) ? self::SUCCESS : self::FAILURE;
        }
        $limit = max(1, min(100, (int) $this->option('limit')));
        $approved = DB::table('rt_cancellation_requests')->whereNotNull('workflow_version')
            ->whereNotNull('supplier_confirmed_at')
            ->whereIn('refund_status', ['full_approved', 'partial_approved', 'processing'])
            ->orderBy('refund_approved_at')->orderBy('id')->limit($limit)->get();
        $pending = DB::table('rt_cancellation_requests')->where('status', 'pending_supplier')
            ->where('sent_at', '<', now()->subMinutes(2))
            ->orderBy('sent_at')->orderBy('id')->limit($limit)->get();
        $requests = $approved->concat($pending);
        $failed = false;
        foreach ($requests as $request) {
            try {
                $service->reconcile($request);
            } catch (Throwable $error) {
                $failed = true;
                Log::warning('Cancellation reconciliation deferred.', ['request_id' => $request->id, 'error_type' => get_class($error)]);
            }
        }
        // Requests waiting on Royal for over 24 h are re-notified (at most daily) so none stay unnoticed.
        $activity->remindStale($limit);
        $activity->deliverPending($limit);

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
