<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Booking voucher</title>
<style>@page{margin:35px}body{font-family:DejaVu Sans,sans-serif;font-size:12px;color:#182b45}h2{font-size:19px}table{width:100%;border-collapse:collapse}td,th{padding:9px;border-bottom:1px solid #ddd;text-align:left;overflow-wrap:break-word}tr{page-break-inside:avoid}thead{display:table-header-group}</style></head><body>
{{-- The bundled Royal logo contains JPEG bytes despite its .webp filename. --}}
@php($royalLogo = base64_encode(file_get_contents(public_path('images/branding/royal-logo.webp'))))
<img src="data:image/jpeg;base64,{{ $royalLogo }}" width="132" height="88" alt="Royal Vacation">
<h2>Hotel booking voucher</h2>
<table>
@foreach([
  'company_name' => ['Company', 'Not available'],
  'booking_no' => ['Booking reference', 'Not available'],
  'hotel_name' => ['Hotel', 'Not available'],
  'hotel_address' => ['Hotel address', 'Not available'],
  'hotel_phone' => ['Hotel telephone', 'Not available'],
  'supplier_reference' => ['Reservation reference', 'Not available'],
  'hotel_confirmation_reference' => ['Hotel confirmation', 'Pending hotel confirmation'],
  'check_in' => ['Check-in', 'Not available'],
  'check_out' => ['Check-out', 'Not available'],
  'rooms_count' => ['Rooms', 'Not available'],
  'room_name' => ['Room type', 'Not specified'],
  'board' => ['Board', 'Not specified'],
] as $key => [$label, $fallback])
<tr><th>{{ $label }}</th><td>{{ $invoice[$key] ?? $fallback }}</td></tr>
@endforeach
</table>
<h2>Guests</h2><table><thead><tr><th>Guest</th><th>Type</th><th>Room</th></tr></thead><tbody>
@foreach($invoice['guests'] as $guest)<tr><td>{{ $guest['name'] }}</td><td>{{ $guest['type'] }}</td><td>{{ $guest['room'] ?? 'Not recorded' }}</td></tr>@endforeach
</tbody></table>
<h2>Cancellation terms</h2>
{{-- One precomputed customer line (BookingVoucherService::cancellationTerms); never a raw timestamp. --}}
<p>{{ $invoice['cancellation']['message'] ?? 'Contact Royal Vacation to verify cancellation terms.' }}</p>
@if(!empty($invoice['cancellation']['public_terms']))<p>{{ $invoice['cancellation']['public_terms'] }}</p>@endif
</body></html>
