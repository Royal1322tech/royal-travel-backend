<?php

namespace App\Jobs;

use App\Http\Controllers\Api\V1\B2B\Bookings\BookingConfirmationController;
use App\Models\User;
use App\Modules\Identity\Services\PermissionService;
use App\Services\Finance\BankTopupService;
use App\Services\Hotels\RateHawkBookingOrchestrator;
use App\Services\Offline\OfflineBooking;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class ResumeHotelAfterTopup implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public string $topupId) {}

    public function handle(): void
    {
        $r = DB::table('rt_wallet_topup_requests')->where('id', $this->topupId)->where('status', 'approved')->firstOrFail();
        $state = 'manual_review';
        try {
            BankTopupService::enabled();
            $u = User::findOrFail($r->user_id);
            abort_unless(app(PermissionService::class)->userCan($u, 'bookings.create', $r->company_id), 403);
            $b = DB::table('rt_bookings as b')->join('rt_orders as o', 'o.id', '=', 'b.order_id')->where('b.id', $r->booking_id)->where('b.company_id', $r->company_id)->where('o.company_id', $r->company_id)->where('o.created_by', $u->id)->select('b.*')->firstOrFail();
            if ($b->source === 'offline') {
                abort_unless((int) BankTopupService::walletCredit($r) === (int) bcmul((string) $b->approved_total, '100', 0), 409, 'OFFLINE_PAYMENT_AMOUNT_MISMATCH');
                $state = app(OfflineBooking::class)->transferApproved($b->id, $r->company_id, $u->id, BankTopupService::walletCredit($r));
            } elseif ($b->status === 'confirmed') {
                $state = 'confirmed';
            } elseif (Carbon::parse($r->expires_at)->isPast()) {
                $state = 'expired';
            } else {
                abort_unless(bccomp((string) $b->approved_total, bcdiv((string) BankTopupService::walletCredit($r), '100', 2), 6) === 0, 409);
                $request = Request::create('/', 'POST', ['accept_price' => true], [], [], ['REMOTE_ADDR' => $r->client_ip ?? '127.0.0.1']);
                $request->attributes->set('authenticated_company_id', $r->company_id);
                $request->setUserResolver(fn () => $u);
                $response = app(BookingConfirmationController::class)->confirm($request, $r->booking_id, app(RateHawkBookingOrchestrator::class));
                $state = $response->getStatusCode() === 200 ? ($response->getData(true)['status'] ?? 'manual_review') : 'manual_review';
            }
        } catch (\Throwable $e) {
            report($e);
        }
        DB::table('rt_wallet_topup_requests')->where('id', $r->id)->update(['confirmation_state' => $state, 'updated_at' => now()]);
    }
}
