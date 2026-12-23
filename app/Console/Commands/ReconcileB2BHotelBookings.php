<?php

namespace App\Console\Commands;

use App\Modules\Bookings\Models\SupplierBookingAttempt;
use App\Modules\Bookings\Models\SupplierExternalReference;
use App\Services\Hotels\RateHawkBookingOrchestrator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

final class ReconcileB2BHotelBookings extends Command
{
    protected $signature = 'bookings:reconcile-b2b-hotels';

    protected $description = 'Reconcile pending B2B sandbox hotel bookings without replaying finish';

    public function handle(RateHawkBookingOrchestrator $flow): int
    {
        if (config('services.ratehawk.environment') !== 'sandbox'
            || config('services.ratehawk.allow_sandbox_finish') !== true) {
            $this->warn('Sandbox reconciliation disabled.');

            return self::SUCCESS;
        }

        $lock = Cache::lock('bookings:reconcile-b2b-hotels', 900);

        if (!$lock->get()) {
            return self::SUCCESS;
        }

        try {
            $bookings = DB::table('rt_bookings as b')
                ->join(
                    'rt_ratehawk_booking_offer_contexts as o',
                    'o.booking_id',
                    '=',
                    'b.id'
                )
                ->where('o.environment', 'sandbox')
                ->where('b.channel', 'b2b')
                ->where('b.service_type', 'hotel')
                ->where('b.currency', 'USD')
                ->whereNotNull('b.company_id')
                ->whereIn('b.status', ['draft', 'pending_supplier'])
                ->whereExists(function ($query) {
                    $query->selectRaw('1')
                        ->from((new SupplierBookingAttempt)->getTable() . ' as a')
                        ->join(
                            (new SupplierExternalReference)->getTable() . ' as r',
                            'r.attempt_id',
                            '=',
                            'a.id'
                        )
                        ->whereColumn('a.booking_id', 'b.id')
                        ->where('a.operation', 'ratehawk_hotel_booking')
                        ->whereIn('a.state', ['processing', 'finish_unknown', 'confirmation_received', 'failure_received'])
                        ->where(function ($due) {
                            $due->whereIn('a.state', ['confirmation_received', 'failure_received'])
                                ->orWhere(function ($pending) {
                                    $pending->whereNull('a.final_status_requested_at')
                                        ->where(function ($due) {
                                            $due->whereNull('a.next_status_poll_at')
                                                ->orWhere('a.next_status_poll_at', '<=', now()->format('Y-m-d H:i:s.uP'));
                                        });
                                });
                        })
                        ->where('r.reference_kind', 'ratehawk_order_id');
                })
                ->select('b.id', 'b.booking_no')
                ->inRandomOrder()
                ->limit(5)
                ->get();

            $this->info('Eligible bookings: ' . $bookings->count());

            foreach ($bookings as $booking) {
                $confirmation = Cache::lock('b2b-confirm:' . $booking->id, 300);
                if (!$confirmation->get()) {
                    continue;
                }
                try {
                    $result = $flow->reconcile($booking->id);

                    $this->line(
                        $booking->booking_no . ': '
                        . ($result['status'] ?? 'unknown')
                    );
                } catch (Throwable $error) {
                    $this->error(
                        $booking->booking_no . ': ' . get_class($error)
                    );
                } finally {
                    $confirmation->release();
                }
            }

            return self::SUCCESS;
        } finally {
            $lock->release();
        }
    }
}
