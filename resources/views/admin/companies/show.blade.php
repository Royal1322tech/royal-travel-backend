@extends('admin.layouts.app')
@section('title','Company Details')
@section('content')
<style>
.rc{color:#02143c;font-size:14px}.rc *{box-sizing:border-box}.rc h1{font-size:25px;margin:0}.rc h2{font-size:16px;margin:0}.rc p{color:#64748b;margin:5px 0}.rc-head,.rc-actions{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}.rc-card{background:#fff;border:1px solid #e5e7eb;border-radius:14px;padding:20px;margin-top:18px}.rc-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:16px}.rc-stat{display:flex;gap:12px;align-items:center}.rc-icon{display:grid;place-items:center;width:42px;height:42px;border-radius:10px;background:#f5ede3;color:#b7731e}.rc-icon svg,.rc-btn svg{width:20px;height:20px}.rc-stat strong{display:block;font-size:26px}.rc small,.rc label{color:#64748b}.rc label{display:block;font-weight:600}.rc input,.rc select{display:block;width:100%;border:1px solid #dce1e7;border-radius:9px;background:#fff;padding:11px;margin-top:7px;color:#02143c}.rc-btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;padding:10px 17px;border:1px solid #b7731e;border-radius:9px;color:#a56216;background:white;text-decoration:none;font-weight:600;cursor:pointer}.rc-primary{background:#b7731e;color:white}.rc-scroll{overflow-x:auto}.rc table{width:100%;border-collapse:collapse;text-align:left;white-space:nowrap;margin-top:16px}.rc th{background:#f1f3f5;color:#475569;font-size:12px}.rc th,.rc td{padding:15px 12px;border-bottom:1px solid #edf0f3}.rc tr:hover td{background:#fafbfc}.rc-badge{display:inline-block;padding:5px 10px;border-radius:6px;background:#eef1f5;color:#475569;font-size:12px;font-weight:600}.rc-approved{background:#e5f5ed;color:#167347}.rc-pending{background:#fff0d5;color:#946000}.rc-rejected,.rc-suspended{background:#fceaea;color:#a32d2d}.rc-alert{padding:12px;background:#e5f5ed;border-radius:9px;margin-top:12px}.rc-error{background:#fceaea;color:#a32d2d}.rc-tools{display:flex;gap:6px}.rc-tools .rc-btn{padding:7px;border-color:#e0e5eb;color:#526074}.rc-tools button:disabled{opacity:.4;cursor:not-allowed}.rc-tools svg{width:17px;height:17px}.rc-filter{display:grid;grid-template-columns:2fr 1fr;gap:16px}@media(max-width:650px){.rc-filter{grid-template-columns:1fr}}

.rc-fields{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:20px;margin-top:20px}.rc-fields strong{display:block;margin-top:6px;overflow-wrap:anywhere}.rc-head form{margin:0}.rc-danger{color:#a32d2d;border-color:#e8c9c9}.rc-finance{background:#f8fafc;padding:16px;border-radius:10px;margin-top:15px}.rc td:last-child{white-space:normal;overflow-wrap:anywhere}
.rc-doc-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,190px),1fr));gap:16px;margin-top:16px}
.rc-doc{display:flex;flex-direction:column;min-width:0;border:1px solid #e5e7eb;border-radius:12px;padding:12px}
.rc-doc-preview{display:grid;place-items:center;min-height:110px;background:#f8fafc;border-radius:8px;color:#a56216}
.rc-doc-preview img{width:100%;height:110px;object-fit:contain}
.rc-doc-preview svg{width:32px;height:32px}
.rc-doc h3{margin:12px 0 4px;font-size:14px;font-weight:700}
.rc-doc-name{overflow-wrap:anywhere;display:block;margin-bottom:12px}
.rc-doc .rc-actions{justify-content:flex-start;gap:8px;margin-top:auto}
.rc-doc .rc-btn{padding:7px 12px}
.rc-id-value{display:block;width:fit-content;max-width:100%;margin:6px 0 8px;overflow-wrap:anywhere;user-select:text}
.rc-id-actions{justify-content:flex-start}
.rc-id-actions .rc-btn{min-height:44px}
.rc-id-actions .rc-btn:focus-visible{outline:2px solid #b7731e;outline-offset:3px}
</style>
<div class="rc">
<a href="{{ route('admin.companies.index') }}" style="color:#64748b;text-decoration:none">← Back to companies</a>
<div class="rc-head" style="margin-top:16px"><div><h1>{{ $company->display_name ?: $company->legal_name }}</h1><p>Company profile and account management</p><span class="rc-badge rc-{{ $company->status }}">{{ ucfirst($company->status) }}</span></div><div class="rc-actions"><a class="rc-btn" href="{{ route('admin.companies.edit',$company->id) }}">Edit Company</a>
@if($company->status === 'pending')
<form method="POST" action="{{ route('admin.companies.approve',$company->id) }}" onsubmit="return confirm('Approve this company and activate its account?')">@csrf @method('PATCH')<button class="rc-btn rc-primary" type="submit">Approve Company</button></form>
@elseif($company->status === 'approved')
<form method="POST" action="{{ route('admin.companies.deactivate',$company->id) }}" onsubmit="return confirm('Deactivate this company?')">@csrf @method('PATCH')<button class="rc-btn rc-danger" type="submit">Deactivate Company</button></form>
@elseif($company->status === 'suspended')
<form method="POST" action="{{ route('admin.companies.activate',$company->id) }}" onsubmit="return confirm('Reactivate this company?')">@csrf @method('PATCH')<button class="rc-btn rc-primary" type="submit">Activate Company</button></form>
@endif</div></div>
@if(session('success'))<div class="rc-alert" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="rc-alert rc-error" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<section class="rc-card"><h2>Company Information</h2><div class="rc-fields">
<div>
    <small>Company ID</small>
    <code class="rc-id-value" id="company-id-value" dir="ltr">{{ $company->id }}</code>
    <div class="rc-actions rc-id-actions">
        <button class="rc-btn" id="copy-company-id" type="button" aria-label="Copy Company ID">Copy</button>
        <small id="company-id-copy-status" role="status"></small>
    </div>
</div>
@foreach(['Legal Name'=>$company->legal_name,'Business Type'=>$company->business_type,'Registration Number'=>$company->registration_no,'Country'=>$company->country_code,'City'=>$company->city,'Employees'=>$company->employee_count ?? '—','Address'=>$company->address,'Created'=>$company->created_at?->format('d M Y')] as $label=>$value)<div><small>{{ $label }}</small><strong>{{ $value ?? '—' }}</strong></div>@endforeach
</div></section>
<section class="rc-card" aria-labelledby="registration-documents-heading">
    <h2 id="registration-documents-heading">Registration Documents</h2>
    @if($registrationDocuments)
        <div class="rc-doc-grid">
            @foreach($registrationDocuments as $document)
                <article class="rc-doc">
                    <div class="rc-doc-preview">
                        @if($document['available'] && $document['image'])
                            <img src="{{ route('admin.companies.documents.show', [$company->id, $document['id']]) }}" alt="" loading="lazy">
                        @else
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M6 3h8l4 4v14H6zM14 3v5h5M8 13h8m-8 4h7"/></svg>
                            @if($document['pdf'])<strong>PDF</strong>@endif
                        @endif
                    </div>
                    <h3>{{ $document['label'] }}</h3>
                    <small class="rc-doc-name"><bdi>{{ $document['name'] }}</bdi></small>
                    @if($document['available'])
                        <div class="rc-actions">
                            <a class="rc-btn" href="{{ route('admin.companies.documents.show', [$company->id, $document['id']]) }}" target="_blank" rel="noopener">View</a>
                            <a class="rc-btn" href="{{ route('admin.companies.documents.show', [$company->id, $document['id'], 'download' => 1]) }}">Download</a>
                        </div>
                    @else
                        <p>File unavailable</p>
                    @endif
                </article>
            @endforeach
        </div>
    @else
        <p>No documents uploaded</p>
    @endif
</section>
<section class="rc-card"><div class="rc-head"><div><h2>B2B Finance — USD</h2><p>Wallet and credit overview</p></div><span class="rc-badge {{ $financeAccount['credit_frozen'] ? 'rc-suspended' : 'rc-approved' }}">Credit: {{ $financeAccount['credit_frozen'] ? 'Frozen' : 'Active' }}</span></div><div class="rc-grid">
@foreach(['Wallet'=>'wallet_cents','Credit limit'=>'credit_limit_cents','Credit used'=>'credit_used_cents','Credit available'=>'credit_available_cents'] as $label=>$key)<div class="rc-finance"><small>{{ $label }}</small><div style="font-size:24px;font-weight:700;margin-top:8px">${{ number_format($financeAccount[$key]/100,2) }}</div></div>@endforeach</div>
@if(app(\App\Modules\Identity\Services\PermissionService::class)->adminCan(auth()->user(),'companies.manage'))
<div class="rc-finance"><h2>Record financial operation</h2><p>Financial operations require authorized admin access. Every operation needs a unique reference and a reason.</p><form method="POST" action="{{ route('admin.companies.finance.update',$company->id) }}">@csrf<div class="rc-fields"><label>Operation<select name="type" required><option value="wallet_topup">Top up wallet</option><option value="set_credit_limit">Set credit limit</option><option value="credit_settlement">Record credit repayment</option><option value="credit_freeze">Freeze credit</option><option value="credit_unfreeze">Unfreeze credit</option></select></label><label>Amount (USD; leave blank for freeze)<input name="amount" inputmode="decimal" placeholder="100.00"></label><label>Unique transaction reference<input name="reference" required maxlength="100"></label><label>Reason<input name="reason" required minlength="5" maxlength="2000"></label></div><div style="margin-top:16px"><button class="rc-btn rc-primary" type="submit">Record financial operation</button></div></form></div>
@endif
<h2 style="margin-top:24px">Recent ledger entries</h2><div class="rc-scroll"><table><thead><tr><th>Time</th><th>Operation</th><th>Amount (USD)</th><th>Reference</th><th>Reason</th></tr></thead><tbody>@forelse($financeEntries as $entry)<tr><td>{{ $entry->created_at }}</td><td>{{ $entry->type }}</td><td>{{ $entry->amount_cents === null ? '—' : number_format($entry->amount_cents/100,2) }}</td><td>{{ $entry->reference }}</td><td>{{ $entry->reason }}</td></tr>@empty<tr><td colspan="5">No financial transactions yet.</td></tr>@endforelse</tbody></table></div></section>
<section class="rc-card"><h2>Company Contacts</h2><div class="rc-scroll"><table><thead><tr><th>Name</th><th>Email</th><th>Phone</th><th>Type</th></tr></thead><tbody>@forelse($contacts as $contact)<tr><td>{{ $contact->full_name }}</td><td>{{ $contact->email ?? '—' }}</td><td>{{ $contact->phone }}</td><td>{{ ucfirst($contact->contact_type) }}</td></tr>@empty<tr><td colspan="4">No contacts found.</td></tr>@endforelse</tbody></table></div></section>
<section class="rc-card"><h2>Company Users</h2><div class="rc-scroll"><table><thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th></tr></thead><tbody>@forelse($members as $member)<tr><td>{{ $member->name }}</td><td>{{ $member->email }}</td><td>{{ $member->role_code }}</td><td><span class="rc-badge">{{ ucfirst($member->status) }}</span></td></tr>@empty<tr><td colspan="4">No users found.</td></tr>@endforelse</tbody></table></div></section>
</div>
@endsection
@push('scripts')
<script>
    document.getElementById('copy-company-id').addEventListener('click', async () => {
        const value = document.getElementById('company-id-value');
        const status = document.getElementById('company-id-copy-status');
        status.textContent = '';

        try {
            await navigator.clipboard.writeText(value.textContent.trim());
            status.textContent = 'Company ID copied.';
        } catch {
            const selection = window.getSelection();
            if (selection) {
                const range = document.createRange();
                range.selectNodeContents(value);
                selection.removeAllRanges();
                selection.addRange(range);
            }
            status.textContent = 'Copy unavailable. You can copy the Company ID manually.';
        }
    });
</script>
@endpush
