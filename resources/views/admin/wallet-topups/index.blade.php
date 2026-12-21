@extends('admin.layouts.app')
@section('title','Wallet Top-up Requests')
@section('content')
<h1 class="text-2xl font-bold">Wallet Top-up Requests</h1><p>Sandbox only — simulated bank transfers.</p>
@if(session('success'))<p>{{ session('success') }}</p>@endif
@foreach($errors->all() as $error)<p class="text-red-700">{{ $error }}</p>@endforeach
<div style="overflow:auto;background:white;padding:20px;border-radius:14px"><table style="width:100%;min-width:1000px;text-align:left"><thead><tr>@foreach(['Reference','Customer / Company','Bank','Amount','Booking','Submitted','Status','Receipt','Action'] as $h)<th style="padding:12px">{{ $h }}</th>@endforeach</tr></thead><tbody>
@forelse($rows as $r)<tr style="border-top:1px solid #ddd"><td style="padding:12px">{{ $r->reference }}</td><td>{{ $r->name }}<div>{{ $r->email }}</div><small>{{ $r->company_id }}</small></td><td>{{ json_decode($r->bank_snapshot,true)['bank_name'] ?? '—' }}</td><td>USD {{ number_format($r->amount_cents/100,2) }}</td><td>{{ $r->booking_no ?? '—' }}</td><td>{{ $r->submitted_at }}</td><td>{{ $r->status }}<div>{{ $r->confirmation_state }}</div>{{ $r->rejection_reason }}</td><td>@if($r->receipt_path)<a href="{{ route('admin.wallet-topups.receipt',$r->id) }}" target="_blank" rel="noopener noreferrer">View receipt</a>@else<span>Not uploaded</span>@endif</td><td>@if($r->status==='pending' && app(\App\Modules\Identity\Services\PermissionService::class)->adminCan(auth()->user(),'wallet_topups.manage'))<form method="POST" action="{{ route('admin.wallet-topups.review',$r->id) }}">@csrf<input name="reason" placeholder="Rejection reason"><button name="decision" value="approve" onclick="return confirm('Approve simulated credit?')">Approve</button><button name="decision" value="reject">Reject</button></form>@endif</td></tr>@empty<tr><td colspan="9">No requests.</td></tr>@endforelse
</tbody></table>{{ $rows->links() }}</div>
@endsection
