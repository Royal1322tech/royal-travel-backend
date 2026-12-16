<!doctype html>
<html lang="en"><body style="font:16px Arial,sans-serif;color:#142744">
    <h1>Royal Travel · Booking confirmed</h1>
    <p>Your hotel booking <strong>{{ $reference }}</strong> is confirmed. Payment is still due.</p>
    <p><strong>Pay {{ $amount }} before {{ $deadline }}.</strong></p>
    <p>If it is not paid by then, Royal Travel starts cancelling the booking automatically. No payment has been taken.</p>
    <dl>
        @foreach(['Hotel' => $hotel, 'Check-in' => $checkIn, 'Check-out' => $checkOut, 'Rooms' => $rooms] as $title => $value)
            @if($value !== null)<dt>{{ $title }}</dt><dd>{{ $value }}</dd>@endif
        @endforeach
    </dl>
    <p>The invoice and voucher are sent after payment.</p>
</body></html>
