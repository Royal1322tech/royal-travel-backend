<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Bookings\Deferred\DeferredPaymentOutbox;
use App\Services\Bookings\Deferred\DeferredPayments;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class DeferredPaymentController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate(['view' => 'nullable|in:open,attention,paid,closed', 'source' => 'nullable|in:ratehawk,offline']);
        $query = DB::table('rt_booking_deferred_payments as d')->join('rt_bookings as b', 'b.id', '=', 'd.booking_id')
            ->join('rt_companies as c', 'c.id', '=', 'b.company_id');
        $unresolved = fn ($q) => $q->whereNotNull('d.release_state')->where('d.release_state', '<>', 'completed');
        $summary = [
            // Confirmed with the supplier or hotel and not paid: what Royal currently carries, at the frozen selling price.
            'payable' => (clone $query)->where('d.state', 'unpaid')->where('b.status', 'confirmed')->selectRaw('COUNT(*) n, COALESCE(SUM(d.amount_minor),0) minor')->first(),
            'unresolved' => (clone $query)->where($unresolved)->selectRaw('COUNT(*) n, COALESCE(SUM(d.amount_minor),0) minor')->first(),
            'overdue' => (clone $query)->where('d.state', 'unpaid')->whereRaw("d.deadline_at <= clock_timestamp() - interval '5 minutes'")->count(),
            'deliveries' => DB::table('rt_outbox_events')->whereNotNull('event_key')->whereIn('state', ['review', 'configuration_missing'])->count(),
        ];
        match ($filters['view'] ?? 'open') {
            'attention' => $query->where(fn ($q) => $q->where($unresolved)->orWhere(fn ($q) => $q->where('d.state', 'unpaid')->whereNotNull('d.review_reason'))),
            'paid' => $query->where('d.state', 'paid'),
            'closed' => $query->where('d.release_state', 'completed'),
            default => $query->where(fn ($q) => $q->where('d.state', 'unpaid')->orWhere($unresolved)),
        };
        if (isset($filters['source'])) {
            $filters['source'] === 'offline' ? $query->where('b.source', 'offline') : $query->whereNull('b.source');
        }

        return view('admin.deferred-payments.index', [
            'rows' => $query->select('d.booking_id', 'd.amount_minor', 'd.currency', 'd.state', 'd.deadline_at', 'd.release_state', 'd.review_reason',
                'b.booking_no', 'b.status', 'b.source', 'c.legal_name')->orderBy('d.deadline_at')->orderBy('d.booking_id')->paginate(25)->withQueryString(),
            'summary' => $summary, 'filters' => $filters, 'operationsConfigured' => DeferredPaymentOutbox::operationsMailbox() !== null,
            'gates' => ['RateHawk' => config('deferred_payment.ratehawk_enabled') === true, 'Offline' => config('deferred_payment.offline_enabled') === true],
        ]);
    }

    public function resume(Request $request, string $booking, DeferredPayments $payments)
    {
        $data = $request->validate(['reason' => 'required|string|max:1000']);
        $payments->resumeAfterReview($booking, (int) $request->user()->getAuthIdentifier(), $data['reason']);

        return back()->with('notice', 'Payment reopened until the original deadline.');
    }
}
