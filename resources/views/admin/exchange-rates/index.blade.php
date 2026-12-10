@extends('admin.layouts.app')
@section('content')
<style>
.fx-page{width:100%;min-width:0;max-width:1152px;margin:auto;padding:24px 16px;color:#02143c;container:fx / inline-size;box-sizing:border-box}
.fx-page *{box-sizing:border-box}.fx-page h1{font-size:28px;line-height:1.3;margin:8px 0}.fx-page h2{font-size:20px;margin:0}.fx-page p{margin:6px 0;overflow-wrap:anywhere}.fx-muted{color:#64748b;font-size:13px}.fx-kicker{font-size:11px;font-weight:700;letter-spacing:1px;text-transform:uppercase;color:#64748b}.fx-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:20px;margin-top:24px}.fx-card{min-width:0;background:#fff;border:1px solid #e2e8f0;border-radius:16px;overflow:hidden;box-shadow:0 2px 5px #02143c08}.fx-header,.fx-form{padding:24px}.fx-header{border-bottom:1px solid #f1f5f9}.fx-heading{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}.fx-heading>div{min-width:0}.fx-badge{display:inline-block;max-width:100%;padding:6px 10px;border-radius:20px;font-size:12px;font-weight:600;overflow-wrap:anywhere}.fx-success{background:#ecfdf5;color:#047857}.fx-warning{background:#fffbeb;color:#92400e}.fx-error{background:#fef2f2;color:#991b1b}.fx-alert{padding:16px;border:1px solid currentColor;border-radius:12px;margin-top:16px;overflow-wrap:anywhere}.fx-alert ul{padding-inline-start:20px}.fx-box{min-width:0;background:#f8fafc;border-radius:12px;padding:16px;margin-top:18px}.fx-preview{border:1px solid #e2e8f0;margin-top:0}.fx-label{font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.4px;color:#64748b}.fx-rate{font-size:24px;font-weight:750;line-height:1.4;overflow-wrap:anywhere;font-variant-numeric:tabular-nums}.fx-form{display:grid;gap:20px}.fx-field{min-width:0}.fx-field label{display:block;margin-bottom:8px;font-size:14px;font-weight:600;color:#334155}.fx-field input,.fx-field select{width:100%;min-width:0;max-width:100%;min-height:44px;border:1px solid #cbd5e1;border-radius:9px;padding:10px 12px;background:white;color:#02143c;font:inherit}.fx-toggle{display:flex;align-items:center;gap:10px;min-height:44px}.fx-toggle input[type=checkbox]{width:18px;height:18px;flex-shrink:0;accent-color:#02143c}.fx-toggle label{display:flex;align-items:center;min-height:44px;font-size:14px;color:#334155;cursor:pointer}.fx-save{width:100%;min-height:46px;border:0;border-radius:9px;background:#02143c;color:white;padding:12px;font:inherit;font-weight:600;cursor:pointer}.fx-save:hover{background:#102e67}.fx-page :focus-visible{outline:2px solid #b7731e;outline-offset:2px}.fx-page :disabled{opacity:.65;cursor:not-allowed}
@container fx (max-width:800px){.fx-grid{grid-template-columns:minmax(0,1fr)}.fx-header,.fx-form{padding:20px}}
@container fx (max-width:480px){.fx-header,.fx-form{padding:14px}.fx-grid{gap:14px}.fx-heading{align-items:flex-start;flex-direction:column}.fx-box{padding:12px}.fx-rate{font-size:21px}.fx-field input,.fx-field select{font-size:16px}.fx-form{gap:16px}}
@media(max-width:480px){.fx-page{padding:16px 8px}.fx-page h1{font-size:23px}}
@supports not (container-type:inline-size){@media(max-width:1100px){.fx-grid{grid-template-columns:minmax(0,1fr)}}}
</style>
<div class="fx-page">
    <header>
        <p class="fx-kicker">Finance / Exchange Rates</p>
        <h1>Exchange Rate Management</h1>
        <p class="fx-muted">Manage the additional conversion markup applied to USD reference rates. Supplier settlement remains in USD.</p>
    </header>
    @if(session('success'))
        <div role="status" class="fx-alert fx-success">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div role="alert" class="fx-alert fx-error"><strong>Unable to save:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    <div class="fx-grid">
        @foreach(['EGP' => 'Egyptian Pound', 'SAR' => 'Saudi Riyal'] as $currency => $label)
            @php
                $rate = $rates[$currency];
                $adjustment = $adjustments[$currency];
                $type = $adjustment?->adjustment_type ?? 'fixed';
                $value = (string) ($adjustment?->adjustment_value ?? '0');
                $enabled = (bool) ($adjustment?->is_enabled ?? false);
                $reference = $rate ? (float) $rate->rate : null;
                $effective = $reference === null ? null : ($enabled ? ($type === 'percentage' ? $reference * (1 + (float) $value / 100) : $reference + (float) $value) : $reference);
            @endphp
            <section class="fx-card" data-fx-card>
                <div class="fx-header">
                    <div class="fx-heading">
                        <div><h2>USD → {{ $currency }}</h2><p class="fx-muted">{{ $label }}</p></div>
                        <span class="fx-badge {{ $rate ? 'fx-success' : 'fx-warning' }}">{{ $rate ? 'Reference rate active' : 'Reference rate unavailable' }}</span>
                    </div>
                    <div class="fx-box">
                        <p class="fx-label">Reference rate · 1 USD</p>
                        <p class="fx-rate">{{ $rate ? number_format($reference, 6, '.', ',') . ' ' . $currency : 'Not available' }}</p>
                        @if($rate)
                            <p class="fx-muted">Effective: {{ $rate->effective_at }} · Expires: {{ $rate->expires_at }}</p>
                        @else
                            <p class="fx-muted">Sync reference rates before displaying verified conversions.</p>
                        @endif
                    </div>
                </div>
                <form action="{{ route('admin.exchange-rates.save') }}" method="POST" class="fx-form" data-fx-form>
                    @csrf
                    <input type="hidden" name="quote_currency" value="{{ $currency }}">
                    <div class="fx-field">
                        <label for="type-{{ $currency }}">Markup type</label>
                        <select id="type-{{ $currency }}" name="adjustment_type" data-type @disabled(!$canManage)>
                            <option value="fixed" @selected($type === 'fixed')>Fixed amount ({{ $currency }} per USD)</option>
                            <option value="percentage" @selected($type === 'percentage')>Percentage (%)</option>
                        </select>
                    </div>
                    <div class="fx-field">
                        <label for="value-{{ $currency }}">Markup value</label>
                        <input id="value-{{ $currency }}" name="adjustment_value" type="number" min="0" step="0.000001" max="1000000" required value="{{ $value }}" data-value @disabled(!$canManage)>
                    </div>
                    <div class="fx-toggle">
                        <input type="hidden" name="is_enabled" value="0" @disabled(!$canManage)>
                        <input id="enabled-{{ $currency }}" type="checkbox" name="is_enabled" value="1" data-enabled @checked($enabled) @disabled(!$canManage)>
                        <label for="enabled-{{ $currency }}">Enable markup</label>
                    </div>
                    <div class="fx-box fx-preview" data-reference="{{ $reference ?? '' }}" data-currency="{{ $currency }}">
                        <p class="fx-label">Effective conversion rate · preview</p>
                        <p class="fx-rate" data-effective>{{ $effective !== null ? number_format($effective, 6, '.', ',') . ' ' . $currency : 'Unavailable' }}</p>
                        <p class="fx-muted" data-hundred>{{ $effective !== null ? '100 USD ≈ ' . number_format($effective * 100, 2, '.', ',') . ' ' . $currency : 'Waiting for reference rate' }}</p>
                        <p class="fx-muted">Preview is illustrative; server-side conversion uses decimal arithmetic.</p>
                    </div>
                    @if($canManage)
                        <button type="submit" class="fx-save">Save {{ $currency }} settings</button>
                    @else
                        <p class="fx-muted">You have read-only access to exchange-rate settings.</p>
                    @endif
                </form>
            </section>
        @endforeach
    </div>
</div>
<script>
(function () {
    document.querySelectorAll('[data-fx-card]').forEach(function (card) {
        const form = card.querySelector('[data-fx-form]');
        const box = card.querySelector('[data-reference]');
        const type = form.querySelector('[data-type]');
        const value = form.querySelector('[data-value]');
        const enabled = form.querySelector('[data-enabled]');
        const effectiveLabel = box.querySelector('[data-effective]');
        const hundredLabel = box.querySelector('[data-hundred]');
        const reference = Number(box.dataset.reference);
        const hasReference = box.dataset.reference !== '' && Number.isFinite(reference) && reference > 0;
        const currency = box.dataset.currency;
        function refresh() {
            const amount = Number(value.value);
            const valid = value.value !== '' && Number.isFinite(amount) && amount >= 0 && amount <= (type.value === 'percentage' ? 100 : 1000000);
            if (!hasReference || !valid) {
                effectiveLabel.textContent = !hasReference ? 'Unavailable' : 'Invalid markup';
                hundredLabel.textContent = !hasReference ? 'Waiting for reference rate' : 'Check markup value';
                return;
            }
            const result = !enabled.checked ? reference : type.value === 'percentage' ? reference * (1 + amount / 100) : reference + amount;
            effectiveLabel.textContent = result.toLocaleString('en-US', {minimumFractionDigits: 6, maximumFractionDigits: 6}) + ' ' + currency;
            hundredLabel.textContent = '100 USD ≈ ' + (result * 100).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + ' ' + currency;
        }
        [type, value, enabled].forEach(function (el) { el.addEventListener('input', refresh); el.addEventListener('change', refresh); });
        refresh();
    });
})();
</script>
@endsection
