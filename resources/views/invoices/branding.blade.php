<div style="margin-bottom:20px">
@if(!empty($branding['logo_data_uri']))
<img src="{{ $branding['logo_data_uri'] }}" style="max-width:220px;max-height:90px;width:auto;height:auto" alt="Company logo">
@endif
<h1 style="font-size:23px;margin:8px 0">{{ $branding['company_name'] ?? $invoice['company_name'] ?? 'Royal Vacation' }}</h1>
<small style="color:#637083">Booking services by Royal Vacation</small>
</div>
