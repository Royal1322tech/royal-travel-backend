@extends('admin.layouts.app')
@section('title', 'Suppliers Management')
@section('styles')
@vite('resources/css/suppliers/index.css')
<style>
.suppliers-page{container:suppliers / inline-size;min-width:0;width:100%;overflow-wrap:anywhere}
.suppliers-page *{box-sizing:border-box}
.suppliers-page .supplier-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px}
.suppliers-page .supplier-stat,.suppliers-page .suppliers-panel{min-width:0;max-width:100%}
.suppliers-page .supplier-filters{display:grid;grid-template-columns:minmax(0,2fr) minmax(0,1fr) auto auto;gap:12px;align-items:center}
.suppliers-page .supplier-filters > *{min-width:0;max-width:100%;min-height:44px}
.suppliers-page .supplier-filters input,.suppliers-page .supplier-filters select{width:100%;font-size:16px}
.suppliers-page .supplier-filters a,.suppliers-page .supplier-filters button{display:inline-flex;align-items:center;justify-content:center;text-align:center}
.suppliers-page .supplier-table-wrap{max-width:100%;overflow-x:auto}
.suppliers-page .supplier-table{width:100%;min-width:680px}
.suppliers-page .supplier-name-cell{min-width:0;display:flex;align-items:center;gap:10px}
.suppliers-page .supplier-avatar{flex-shrink:0}
.suppliers-page .supplier-name-cell a{min-width:0;overflow-wrap:anywhere;white-space:normal}
.suppliers-page .supplier-mobile-label{display:none}
.suppliers-page .supplier-pagination{max-width:100%;overflow-x:auto}
.suppliers-page :is(a,button,input,select):focus-visible{outline:2px solid #b7731e;outline-offset:2px}
@container suppliers (max-width:1000px){
 .suppliers-page .supplier-stats{grid-template-columns:repeat(2,minmax(0,1fr))}
 .suppliers-page .supplier-filters{grid-template-columns:repeat(2,minmax(0,1fr))}
}
@container suppliers (max-width:640px){
 .suppliers-page .suppliers-heading h1{font-size:23px}
 .suppliers-page .supplier-stats{gap:10px}
 .suppliers-page .supplier-stat{padding:14px}
 .suppliers-page .supplier-filters{grid-template-columns:minmax(0,1fr)}
 .suppliers-page .supplier-filters > *{width:100%}
 .suppliers-page .supplier-table-wrap{overflow:visible;padding:12px}
 .suppliers-page .supplier-table,.suppliers-page .supplier-table tbody{display:block;width:100%;min-width:0}
 .suppliers-page .supplier-table thead{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap}
 .suppliers-page .supplier-table tbody tr{display:block;border:1px solid #e4e9f1;border-radius:12px;margin-bottom:12px;background:#fff;padding:8px 12px}
 .suppliers-page .supplier-table tbody td{display:grid;grid-template-columns:minmax(0, .8fr) minmax(0,1.2fr);gap:10px;width:100%;min-width:0;padding:12px 0;text-align:left;white-space:normal;border-bottom:1px solid #edf0f4;overflow-wrap:anywhere}
 .suppliers-page .supplier-table tbody td:first-child,.suppliers-page .supplier-table tbody td.supplier-empty{display:block}
 .suppliers-page .supplier-table tbody td:last-child{border-bottom:0}
 .suppliers-page .supplier-mobile-label{display:block;font-size:12px;font-weight:600;color:#64748b}
 .suppliers-page .supplier-value{min-width:0;overflow-wrap:anywhere}
 .suppliers-page .supplier-status{white-space:normal;max-width:100%}
 .suppliers-page .supplier-name-cell a{display:inline-flex;align-items:center;min-height:44px}
}
@container suppliers (max-width:360px){
 .suppliers-page .supplier-stats{grid-template-columns:minmax(0,1fr)}
 .suppliers-page .supplier-table tbody td{grid-template-columns:minmax(0,1fr);gap:4px}
}
</style>
@endsection
@section('content')
<div class="suppliers-page">
    <div class="suppliers-heading"><div><p class="suppliers-eyebrow">MANAGEMENT</p><h1>Suppliers</h1><p>Manage hotel suppliers and their integration status.</p></div></div>
    <div class="supplier-stats">
        <div class="supplier-stat"><span>Total Suppliers</span><strong>{{ $stats['total'] }}</strong></div>
        <div class="supplier-stat"><span>Pending</span><strong>{{ $stats['pending'] }}</strong></div>
        <div class="supplier-stat"><span>Active</span><strong>{{ $stats['active'] }}</strong></div>
        <div class="supplier-stat"><span>Inactive</span><strong>{{ $stats['inactive'] }}</strong></div>
    </div>
    <div class="suppliers-panel">
        <div class="suppliers-panel-header"><div><h2>Supplier Directory</h2><p>All connected and pending hotel suppliers.</p></div></div>
        <form method="GET" action="{{ route('admin.suppliers.index') }}" class="supplier-filters">
            <input type="search" name="search" value="{{ $search }}" aria-label="Search suppliers" placeholder="Search supplier, code or adapter...">
            <select name="status" aria-label="Filter by status">
                <option value="">All statuses</option>
                <option value="pending" @selected($status==='pending')>Pending</option>
                <option value="active" @selected($status==='active')>Active</option>
                <option value="inactive" @selected($status==='inactive')>Inactive</option>
            </select>
            <button type="submit">Apply Filters</button>
            <a href="{{ route('admin.suppliers.index') }}">Reset</a>
        </form>
        <div class="supplier-table-wrap" role="region" aria-label="Supplier directory" tabindex="0">
            <table class="supplier-table" role="table">
                <thead role="rowgroup"><tr role="row">
                    <th scope="col" role="columnheader">Supplier</th><th scope="col" role="columnheader">Code</th><th scope="col" role="columnheader">Adapter</th><th scope="col" role="columnheader">Status</th><th scope="col" role="columnheader">Created</th>
                </tr></thead>
                <tbody role="rowgroup">
                    @forelse ($suppliers as $supplier)
                    <tr role="row">
                        <td role="cell"><div class="supplier-name-cell"><span class="supplier-avatar">{{ strtoupper(substr($supplier->name, 0, 1)) }}</span><a href="{{ route('admin.suppliers.show', $supplier->id) }}" class="font-bold text-[#02143C] hover:underline">{{ $supplier->name }}</a></div></td>
                        <td role="cell"><span class="supplier-mobile-label" aria-hidden="true">Code</span><span class="supplier-value">{{ $supplier->code }}</span></td>
                        <td role="cell"><span class="supplier-mobile-label" aria-hidden="true">Adapter</span><span class="supplier-value">{{ $supplier->adapter_code ?? '—' }}</span></td>
                        <td role="cell"><span class="supplier-mobile-label" aria-hidden="true">Status</span><span class="supplier-value"><span class="supplier-status supplier-status--{{ in_array($supplier->status, ['pending', 'active', 'inactive'], true) ? $supplier->status : 'other' }}">{{ ucfirst($supplier->status) }}</span></span></td>
                        <td role="cell"><span class="supplier-mobile-label" aria-hidden="true">Created</span><span class="supplier-value">{{ \Illuminate\Support\Carbon::parse($supplier->created_at)->format('d M Y') }}</span></td>
                    </tr>
                    @empty
                    <tr role="row"><td role="cell" colspan="5" class="supplier-empty">No suppliers found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="supplier-pagination">{{ $suppliers->links() }}</div>
    </div>
</div>
@endsection
