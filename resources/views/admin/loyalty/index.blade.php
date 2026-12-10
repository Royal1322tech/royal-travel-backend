@extends('admin.layouts.app')
@section('title', 'B2B Loyalty Points')
@section('content')
<style>
.rl{--navy:#02143c;--gold:#b7731e;--line:#e5e9ef;color:var(--navy);font-size:14px}.rl *{box-sizing:border-box}.rl h1{font-size:26px;font-weight:750;margin:0}.rl h2{font-size:17px;font-weight:700;margin:0}.rl p{color:#64748b;margin:6px 0;line-height:1.6}.rl-head{display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap;margin-bottom:22px}.rl-kicker{font-size:11px;letter-spacing:.12em;font-weight:700;color:var(--gold);margin-bottom:7px}.rl-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px;margin-bottom:18px}.rl-card{background:white;border:1px solid var(--line);border-radius:14px;padding:22px;min-width:0;margin-bottom:18px}.rl-grid>.rl-card{margin:0}.rl-icon{display:grid;place-items:center;width:42px;height:42px;border-radius:10px;background:#f6ede2;color:var(--gold);flex-shrink:0}.rl-icon svg{width:22px;height:22px}.rl-section-head{display:flex;align-items:center;gap:12px;margin-bottom:18px}.rl-stat{font-size:28px;font-weight:750;margin-top:12px}.rl-caption{font-size:12px;color:#64748b}.rl label{display:block;font-size:13px;font-weight:600;margin:15px 0 6px}.rl input,.rl select,.rl textarea{width:100%;display:block;border:1px solid #dce2e9;border-radius:9px;padding:11px 12px;background:white;color:var(--navy);font:inherit}.rl textarea{min-height:85px;resize:vertical}.rl input:focus,.rl select:focus,.rl textarea:focus{outline:2px solid #b7731e;outline-offset:1px}.rl-btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;background:var(--gold);color:white;border:0;border-radius:9px;padding:11px 18px;font-weight:650;cursor:pointer;margin-top:18px}.rl-btn:hover{background:#985e18}.rl-btn svg{width:17px;height:17px}.rl-scroll{overflow-x:auto}.rl table{width:100%;border-collapse:collapse;text-align:left;white-space:nowrap}.rl th{background:#f4f6f8;color:#64748b;font-size:12px;font-weight:650}.rl th,.rl td{padding:14px 12px;border-bottom:1px solid #edf0f4}.rl tbody tr:hover{background:#fafbfc}.rl td.rl-wrap{white-space:normal;min-width:150px;overflow-wrap:anywhere}.rl-pill{display:inline-flex;align-items:center;gap:6px;padding:5px 10px;border-radius:6px;background:#eef1f5;color:#526074;font-size:12px;font-weight:600}.rl-green{background:#e5f5ed;color:#167347}.rl-amber{background:#fff0d5;color:#946000}.rl-alert{padding:14px;border-radius:9px;background:#e5f5ed;color:#167347;margin-bottom:16px}.rl-error{background:#fceaea;color:#a32d2d}.rl-error p{color:inherit}.rl-empty{text-align:center;color:#64748b;padding:30px!important}.rl-pagination{margin-top:18px}.rl-forms{align-items:stretch} .rl .rl-forms > .rl-card{display:flex;flex-direction:column;height:auto!important;min-height:0;align-self:stretch}.rl .rl-forms > .rl-card > form{display:flex;flex-direction:column;flex:1 0 auto;height:auto!important;min-height:0!important;max-height:none!important;margin:0;position:static}.rl .rl-forms .rl-form-body{flex:0 0 auto;height:auto!important;min-height:0!important;margin-bottom:20px}.rl .rl-forms form > .rl-btn{position:static!important;transform:none!important;float:none!important;align-self:flex-start;flex:0 0 auto;margin: auto 0 0!important;width:auto;min-height:42px}.rl .rl-forms .rl-section-head{flex:0 0 auto}.rl-number{font-variant-numeric:tabular-nums;font-weight:650}@media(max-width:800px){.rl-grid{grid-template-columns:1fr}.rl-card{padding:16px}}

/* Responsive layout scoped to loyalty page */
.rl{container:loyalty / inline-size;width:100%;min-width:0;max-width:1480px;margin-inline:auto;overflow-wrap:anywhere}
.rl .rl-grid,.rl .rl-card,.rl .rl-section-head>div,.rl .rl-head>div,.rl form,.rl .rl-form-body{min-width:0;max-width:100%}
.rl input,.rl select,.rl textarea,.rl-btn{min-height:44px;max-width:100%}
.rl .rl-scroll,.rl .rl-pagination{max-width:100%;overflow-x:auto;overscroll-behavior-inline:contain}
.rl .rl-pill{white-space:normal;max-width:100%;overflow-wrap:anywhere}
.rl .rl-stat{overflow-wrap:anywhere}
.rl .rl-mobile-label{display:none}
.rl .rl-cell-value{min-width:0;max-width:100%}
.rl button:focus-visible,.rl a:focus-visible{outline:2px solid var(--gold);outline-offset:3px}
@container loyalty (max-width:850px){
 .rl .rl-forms{grid-template-columns:minmax(0,1fr)}
 .rl .rl-card{padding:18px}
}
@container loyalty (max-width:640px){
 .rl .rl-grid{grid-template-columns:minmax(0,1fr);gap:12px}
 .rl .rl-card{padding:14px;margin-bottom:14px}
 .rl .rl-grid>.rl-card{margin:0}
 .rl h1{font-size:22px}.rl h2{font-size:16px}.rl .rl-stat{font-size:24px}
 .rl .rl-head{align-items:flex-start;flex-direction:column;gap:10px}
 .rl .rl-section-head{align-items:flex-start;gap:10px}
 .rl .rl-forms form>.rl-btn{width:100%;align-self:stretch;min-height:44px}
 .rl input,.rl select,.rl textarea{font-size:16px}
 .rl .rl-scroll{overflow:visible}
 .rl table,.rl tbody,.rl tbody tr{display:block;width:100%;white-space:normal}
 .rl thead{position:absolute;width:1px;height:1px;padding:0;overflow:hidden;clip-path:inset(50%);white-space:nowrap}
 .rl tbody tr{border:1px solid var(--line);border-radius:10px;padding:8px 12px;margin-bottom:10px;background:#fff}
 .rl tbody td,.rl tbody td.rl-wrap{display:grid;grid-template-columns:minmax(0, 40%) minmax(0,1fr);gap:10px;align-items:start;min-width:0;white-space:normal;padding:10px 0;overflow-wrap:anywhere}
 .rl tbody td:last-child{border-bottom:0}
 .rl .rl-mobile-label{display:block;color:#64748b;font-size:12px;font-weight:650}
 .rl tbody td.rl-empty{display:block;padding:20px 8px!important;text-align:center}
}
@container loyalty (max-width:360px){.rl tbody td,.rl tbody td.rl-wrap{grid-template-columns:minmax(0,1fr);gap:4px}.rl .rl-card{padding:12px}.rl .rl-icon{width:36px;height:36px}}

</style>
@php
    $canManage = auth()->user() !== null;
    $pageCompanies = $companies->getCollection();
    $companiesWithPoints = $pageCompanies->filter(fn($company) => ($company->balances['available'] ?? 0) > 0 || ($company->balances['pending'] ?? 0) > 0);
    $icons = [
        'star'=>'<path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2-5.6-3-5.6 3 1.1-6.2L3 9.6l6.2-.9z"/>',
        'clock'=>'<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'rule'=>'<path d="M4 7h16M4 17h16"/><circle cx="9" cy="7" r="2" fill="white"/><circle cx="15" cy="17" r="2" fill="white"/>',
        'adjust'=>'<path d="M4 7h16M12 3v8M4 17h16"/>',
        'building'=>'<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 7h2m4 0h2M8 11h2m4 0h2M10 21v-5h4v5"/>',
        'ledger'=>'<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h6M9 12h6M9 16h4"/>',
    ];
@endphp
<div class="rl">
 <header class="rl-head"><div><div class="rl-kicker">FINANCE / LOYALTY</div><h1>B2B Loyalty Points</h1><p>Manage booking rewards and manual company adjustments.</p></div><span class="rl-pill rl-amber">Redemption disabled</span></header>
 @if(session('success'))<div class="rl-alert" role="status">{{ session('success') }}</div>@endif
 @if($errors->any())<div class="rl-alert rl-error" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
 <div class="rl-grid">
 @foreach(['Available points'=>['available','star'],'Pending points'=>['pending','clock']] as $label=>$item)
 <section class="rl-card"><div class="rl-section-head"><span class="rl-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $icons[$item[1]] !!}</svg></span><div><h2>{{ $label }}</h2><span class="rl-caption">Companies on this page</span></div></div><div class="rl-stat">{{ number_format($pageCompanies->sum(fn($company) => $company->balances[$item[0]])) }}</div></section>
 @endforeach
 </div>
 <div class="rl-grid rl-forms">
 <section class="rl-card"><div class="rl-section-head"><span class="rl-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">{!! $icons['rule'] !!}</svg></span><div><h2>Reward Rule</h2><p>USD hotel rewards: 5 points per 100 USD, credited on confirmation.</p></div></div>
 <form method="POST" action="{{ route('admin.loyalty.rules.save') }}">@csrf
 <div class="rl-form-body"><p>USD rewards are fixed at 5%. Other saved rules are retained but new non-USD awards are not enabled.</p>
 <label for="rl-rule-company">Company</label><select id="rl-rule-company" name="company_id"><option value="">All companies</option>@foreach($companies as $company)<option value="{{ $company->id }}">{{ $company->display_name ?: $company->legal_name }}</option>@endforeach</select>
 <label for="rl-currency">Currency</label><input id="rl-currency" name="currency" value="USD" required maxlength="3">
 <label for="rl-rate">Points per 100</label><input id="rl-rate" type="number" step="0.0001" min="0" max="100000" name="points_per_100" required value="5">
 <label for="rl-enabled">Enabled</label><select id="rl-enabled" name="enabled"><option value="0">No (safe default)</option><option value="1">Yes</option></select></div>
 <button class="rl-btn" type="submit">Save rule</button></form></section>
 <section class="rl-card"><div class="rl-section-head"><span class="rl-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">{!! $icons['adjust'] !!}</svg></span><div><h2>Manual Adjustment</h2><p>Add or deduct company reward points.</p></div></div>
 <form method="POST" action="{{ route('admin.loyalty.adjust') }}">@csrf<div class="rl-form-body">
 <label for="rl-adjust-company">Company</label><select id="rl-adjust-company" name="company_id" required>@foreach($companies as $company)<option value="{{ $company->id }}">{{ $company->display_name ?: $company->legal_name }}</option>@endforeach</select>
 <label for="rl-action">Action</label><select id="rl-action" name="action"><option value="credit">Add points</option><option value="debit">Deduct points</option></select>
 <label for="rl-points">Points</label><input id="rl-points" name="points" type="number" min="1" max="1000000" required>
 <label for="rl-reason">Reason</label><textarea id="rl-reason" name="reason" required minlength="5" maxlength="1000" placeholder="Enter adjustment reason"></textarea></div><button class="rl-btn" type="submit">Record adjustment</button></form></section>
 </div>
 <section class="rl-card"><div class="rl-section-head"><span class="rl-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">{!! $icons['rule'] !!}</svg></span><div><h2>Active / Saved Rules</h2><p>Reward configurations and effective periods.</p></div></div><div class="rl-scroll"><table role="table"><thead role="rowgroup"><tr role="row"><th scope="col" role="columnheader">Company</th><th scope="col" role="columnheader">Currency</th><th scope="col" role="columnheader">Points / 100</th><th scope="col" role="columnheader">Enabled</th><th scope="col" role="columnheader">Effective from</th></tr></thead><tbody role="rowgroup">@forelse($rules as $rule)<tr role="row"><td role="cell"><span class="rl-mobile-label" aria-hidden="true">Company</span><div class="rl-cell-value">{{ $rule->legal_name ?: 'All companies' }}</div></td><td role="cell"><span class="rl-mobile-label" aria-hidden="true">Currency</span><div class="rl-cell-value">{{ $rule->currency }}</div></td><td class="rl-number" role="cell"><span class="rl-mobile-label" aria-hidden="true">Points / 100</span><div class="rl-cell-value">{{ $rule->points_per_100 }}</div></td><td role="cell"><span class="rl-mobile-label" aria-hidden="true">Enabled</span><div class="rl-cell-value"><span class="rl-pill {{ $rule->enabled ? 'rl-green' : '' }}">{{ $rule->enabled ? 'Yes' : 'No' }}</span></div></td><td role="cell"><span class="rl-mobile-label" aria-hidden="true">Effective from</span><div class="rl-cell-value">{{ $rule->effective_from }}</div></td></tr>@empty<tr role="row"><td colspan="5" class="rl-empty">No rules yet.</td></tr>@endforelse</tbody></table></div></section>
 <section class="rl-card"><div class="rl-section-head"><span class="rl-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">{!! $icons['building'] !!}</svg></span><div><h2>Company Points</h2><p>Companies with available or pending points.</p></div></div><div class="rl-scroll"><table role="table"><thead role="rowgroup"><tr role="row"><th scope="col" role="columnheader">Company</th><th scope="col" role="columnheader">Available</th><th scope="col" role="columnheader">Pending</th></tr></thead><tbody role="rowgroup">@forelse($companiesWithPoints as $company)<tr role="row"><td role="cell"><span class="rl-mobile-label" aria-hidden="true">Company</span><div class="rl-cell-value">{{ $company->display_name ?: $company->legal_name }}</div></td><td role="cell"><span class="rl-mobile-label" aria-hidden="true">Available</span><div class="rl-cell-value"><span class="rl-pill rl-green">{{ $company->balances['available'] }}</span></div></td><td role="cell"><span class="rl-mobile-label" aria-hidden="true">Pending</span><div class="rl-cell-value"><span class="rl-pill rl-amber">{{ $company->balances['pending'] }}</span></div></td></tr>@empty<tr role="row"><td colspan="3" class="rl-empty">No companies with points on this page.</td></tr>@endforelse</tbody></table></div><div class="rl-pagination">{{ $companies->links() }}</div></section>
 <section class="rl-card"><div class="rl-section-head"><span class="rl-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">{!! $icons['ledger'] !!}</svg></span><div><h2>Recent Transactions</h2><p>Latest recorded loyalty point movements.</p></div></div><div class="rl-scroll"><table role="table"><thead role="rowgroup"><tr role="row"><th scope="col" role="columnheader">Date</th><th scope="col" role="columnheader">Company</th><th scope="col" role="columnheader">Type</th><th scope="col" role="columnheader">Points</th><th scope="col" role="columnheader">Bucket</th><th scope="col" role="columnheader">Booking</th><th scope="col" role="columnheader">Note</th></tr></thead><tbody role="rowgroup">@forelse($entries as $entry)<tr role="row"><td role="cell"><span class="rl-mobile-label" aria-hidden="true">Date</span><div class="rl-cell-value">{{ $entry->created_at }}</div></td><td role="cell"><span class="rl-mobile-label" aria-hidden="true">Company</span><div class="rl-cell-value">{{ $entry->legal_name }}</div></td><td role="cell"><span class="rl-mobile-label" aria-hidden="true">Type</span><div class="rl-cell-value">{{ $entry->entry_type }}</div></td><td class="rl-number" role="cell"><span class="rl-mobile-label" aria-hidden="true">Points</span><div class="rl-cell-value">{{ $entry->points }}</div></td><td role="cell"><span class="rl-mobile-label" aria-hidden="true">Bucket</span><div class="rl-cell-value"><span class="rl-pill {{ $entry->balance_bucket === 'available' ? 'rl-green' : ($entry->balance_bucket === 'pending' ? 'rl-amber' : '') }}">{{ $entry->balance_bucket }}</span></div></td><td role="cell"><span class="rl-mobile-label" aria-hidden="true">Booking</span><div class="rl-cell-value">{{ $entry->booking_id ?: '—' }}</div></td><td class="rl-wrap" role="cell"><span class="rl-mobile-label" aria-hidden="true">Note</span><div class="rl-cell-value">{{ $entry->note }}</div></td></tr>@empty<tr role="row"><td colspan="7" class="rl-empty">No transactions.</td></tr>@endforelse</tbody></table></div></section>
</div>
@endsection
