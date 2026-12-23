<!doctype html><html lang="en"><head><meta charset="utf-8"><title>{{ $invoice['invoice_no'] }}</title><style>body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#182b45;margin:20px}h1{font-size:24px}table{width:100%;border-collapse:collapse}td,th{padding:7px;border-bottom:1px solid #ddd;text-align:left}tr{page-break-inside:avoid}thead{display:table-header-group}small{color:#555}</style></head><body>
@include('invoices.branding')<h2>Hotel booking invoice</h2><p>{{ $invoice['invoice_no'] }} · {{ $invoice['issued_at'] }}</p>
<table>@foreach(['booking_no'=>'Booking reference','booking_status'=>'Booking status','company_name'=>'Company','company_legal_name'=>'Legal company name','customer_name'=>'Customer','hotel_name'=>'Hotel','check_in'=>'Check-in','check_out'=>'Check-out','rooms_count'=>'Rooms','nights'=>'Nights'] as $key=>$label)<tr><th>{{ $label }}</th><td>{{ $invoice[$key] ?? 'Not recorded' }}</td></tr>@endforeach</table>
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
@if($invoice['cancellation']['customer_cancellation_charge'] !== null)
<p>Customer cancellation charge: {{ $invoice['currency'] }} {{ $invoice['cancellation']['customer_cancellation_charge'] }}</p>
@endif
@if($invoice['cancellation']['customer_refund_amount'] !== null)
<p>Customer refund: {{ $invoice['currency'] }} {{ $invoice['cancellation']['customer_refund_amount'] }}</p>
@endif
@endif
<small>Booking and contact details reflect current records; invoice number, issue date and amounts reflect the issued invoice.</small></body></html>
