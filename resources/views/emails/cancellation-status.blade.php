<!doctype html>
<html lang="en"><body style="font:16px Arial,sans-serif;color:#142744">
    <h1>Royal Vacation</h1>
    <h2>{{ $label }}</h2>
    <p>Booking <strong>{{ $fields['reference'] }}</strong></p>
    <dl>
        @foreach(['hotel'=>'Hotel','check_in'=>'Check-in','check_out'=>'Check-out','deadline'=>'Royal cancellation deadline (UTC)','status'=>'Cancellation status'] as $key => $title)
            @if($fields[$key] !== null)<dt>{{ $title }}</dt><dd>{{ str_replace('_', ' ', $fields[$key]) }}</dd>@endif
        @endforeach
        @foreach(['customer_total'=>'Original booking total','customer_cancellation_charge'=>'Customer cancellation charge','customer_refund_amount'=>'Customer refund'] as $key => $title)
            @if(($fields[$key] ?? null) !== null && $fields['currency'] !== null)
                <dt>{{ $title }}</dt><dd>{{ $fields['currency'] }} {{ $fields[$key] }}</dd>
            @endif
        @endforeach
    </dl>
    <p>For help with this booking, contact Royal Vacation support.</p>
</body></html>
