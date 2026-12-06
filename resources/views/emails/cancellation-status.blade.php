<!doctype html>
<html lang="en"><body style="font:16px Arial,sans-serif;color:#142744">
    <h1>Royal Vacation</h1>
    <h2>{{ $label }}</h2>
    <p>Booking <strong>{{ $fields['reference'] }}</strong></p>
    <dl>
        @foreach(['hotel'=>'Hotel','check_in'=>'Check-in','check_out'=>'Check-out','deadline'=>'Royal cancellation deadline (UTC)','status'=>'Cancellation status','refund_status'=>'Refund status'] as $key => $title)
            @if($fields[$key] !== null)<dt>{{ $title }}</dt><dd>{{ str_replace('_', ' ', $fields[$key]) }}</dd>@endif
        @endforeach
        @foreach(['paid'=>'Original agency purchase amount','charge'=>'Estimated cancellation charge','approved'=>'Approved agency wallet refund','settled'=>'Settled agency wallet refund'] as $key => $title)
            @if($fields[$key] !== null)<dt>{{ $title }}</dt><dd>{{ $fields['currency'] }} {{ number_format($fields[$key] / 100, 2) }}</dd>@endif
        @endforeach
    </dl>
    <p>For help with this booking, contact Royal Vacation support.</p>
</body></html>
