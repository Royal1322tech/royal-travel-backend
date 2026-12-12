<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Api\V1\B2B\BankTransferController;
use App\Http\Controllers\Controller;
use App\Services\Finance\BankTransferFunding;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class WalletTopupController extends Controller
{
    private function query()
    {
        return DB::table('rt_wallet_topup_requests as t')
            ->join('users as u', 'u.id', '=', 't.user_id')
            ->join('rt_companies as c', 'c.id', '=', 't.company_id')
            ->leftJoin('rt_bookings as b', 'b.id', '=', 't.booking_id')
            ->select('t.*', 'u.name as submitter_name', 'c.legal_name as company_name', 'b.booking_no');
    }

    public function index(Request $request)
    {
        $data = $request->validate(['status' => 'nullable|in:instructions,pending,approved,rejected',
            'q' => 'nullable|string|max:120']);
        $rows = $this->query()
            ->when($data['status'] ?? null, fn ($q, $status) => $q->where('t.status', $status))
            ->when($data['q'] ?? null, fn ($q, $term) => $q->where(fn ($q) => $q
                ->where('t.reference', 'ilike', '%'.$term.'%')->orWhere('c.legal_name', 'ilike', '%'.$term.'%')))
            ->orderByDesc('t.created_at')->paginate(25)->withQueryString();
        return view('admin.wallet-topups.index', [
            'rows' => $rows,
            'pending' => DB::table('rt_wallet_topup_requests')->where('workflow_version', BankTransferFunding::VERSION)
                ->where('status', 'pending')->count(),
        ]);
    }

    public function show(Request $request, string $id)
    {
        return view('admin.wallet-topups.show', [
            'row' => $this->query()->where('t.id', $id)->firstOrFail(),
            'history' => DB::table('rt_bank_transfer_events')->where('request_id', $id)->orderBy('created_at')->get(),
            'notices' => $request->user()->notifications()->where('data', 'like', '%'.$id.'%')->get(),
        ]);
    }

    public function receipt(Request $request, string $id)
    {
        return BankTransferController::file($request, DB::table('rt_wallet_topup_requests')->where('id', $id)->firstOrFail());
    }

    public function review(Request $request, string $id, BankTransferFunding $service)
    {
        BankTransferFunding::enabled();
        $data = $request->validate([
            'decision' => 'required|in:approve,reject',
            'funds_received' => 'exclude_unless:decision,approve|required|accepted',
            'bank_reference' => 'required_if:decision,approve|nullable|string|max:120',
            'verified_amount_cents' => 'nullable|integer|min:1|max:100000000',
            'verified_currency' => 'nullable|in:USD',
            'reason' => 'required_if:decision,reject|nullable|string|max:2000',
        ]);
        $service->review($id, $request->user(), $data);
        return back()->with('success', 'Decision saved. Any booking must be confirmed separately by the customer.');
    }
}
