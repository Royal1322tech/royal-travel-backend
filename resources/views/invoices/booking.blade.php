<!doctype html><html lang="en"><head><meta charset="utf-8"><title>{{ $invoice['invoice_no'] }}</title><style>body{font-family:DejaVu Sans,sans-serif;font-size:12px;color:#182b45;margin:32px}h1{font-size:24px}table{width:100%;border-collapse:collapse}td,th{padding:10px;border-bottom:1px solid #ddd;text-align:left}small{color:#555}</style></head><body>
<h1>Royal Travel</h1><h2>Hotel booking invoice</h2><p>{{ $invoice['invoice_no'] }} · {{ $invoice['issued_at'] }}</p>
<table>@foreach(['booking_no'=>'Booking reference','booking_status'=>'Booking status','company_name'=>'Company','customer_name'=>'Customer','hotel_name'=>'Hotel','check_in'=>'Check-in','check_out'=>'Check-out','rooms_count'=>'Rooms','nights'=>'Nights'] as $key=>$label)<tr><th>{{ $label }}</th><td>{{ $invoice[$key] ?? 'Not recorded' }}</td></tr>@endforeach</table>
@if(!empty($invoice['guests']))
<h2>Guests</h2>
<table>
    <thead><tr><th>Name</th><th>Guest type</th><th>Room</th></tr></thead>
    <tbody>
        @foreach($invoice['guests'] as $guest)
            <tr><td>{{ $guest['name'] }}</td><td>{{ ucfirst($guest['type']) }}</td><td>{{ $guest['room'] ?? 'Not recorded' }}</td></tr>
        @endforeach
    </tbody>
</table>
@endif
<h2>Invoice items</h2><table><tr><th>Description</th><th>Amount</th></tr>@foreach($invoice['items'] as $item)<tr><td>{{ $item['description'] }}</td><td>{{ $invoice['currency'] }} {{ $item['amount'] }}</td></tr>@endforeach<tr><th>Total</th><th>{{ $invoice['currency'] }} {{ $invoice['total'] }}</th></tr></table>
@if($invoice['cancellation'])
<h2>Cancellation adjustment</h2>
<p>Booking cancelled. The original invoice total remains unchanged.</p>
@if($invoice['cancellation']['agency_wallet_refund_status'])
<p>Agency wallet refund status: {{ str_replace('_', ' ', $invoice['cancellation']['agency_wallet_refund_status']) }}</p>
@endif
@if($invoice['cancellation']['agency_wallet_refund_cents'] !== null)
<p>Settled agency wallet credit: {{ $invoice['currency'] }} {{ number_format($invoice['cancellation']['agency_wallet_refund_cents'] / 100, 2) }}.</p>
@endif
@endif
<small>Booking and contact details reflect current records; invoice number, issue date and amounts reflect the issued invoice.</small></body></html>
