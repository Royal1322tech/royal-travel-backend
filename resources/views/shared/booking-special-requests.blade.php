@php($special = app(\App\Services\Bookings\BookingSpecialRequests::class)->read($booking->id))
@if($special)
<section class="card" style="padding:20px;margin:20px 0">
<h2>Special requests</h2>
<p style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $special['text'] }}</p>
<p>Delivery status: {{ str_replace('_', ' ', $special['delivery_status']) }}</p>
@if($special['supplier_accepted_at'])<p>Supplier accepted at {{ $special['supplier_accepted_at'] }}. Hotel confirmation remains pending.</p>@endif
@if($special['follow_up'])<p>Royal Operations follow-up: {{ str_replace('_', ' ', $special['follow_up']['status']) }}</p>@endif
<p>{{ $special['disclaimer_en'] }}</p>
<p lang="ar" dir="rtl">{{ $special['disclaimer_ar'] }}</p>
</section>
@endif
