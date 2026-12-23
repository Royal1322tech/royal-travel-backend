<!doctype html>
<html lang="en"><body style="font:16px Arial,sans-serif;color:#142744">
    <img src="cid:{{ \App\Services\Bookings\RoyalDocumentLogo::CID }}" width="132" height="88" alt="Royal Vacation">
    <h1>Royal Vacation</h1>
    <h2>{{ $label }}</h2>
    <p>Booking <strong>{{ $fields['reference'] }}</strong></p>
    @php
        $outcomeText = [
            'cancelled_refunded' => 'Your booking has been cancelled.',
            'cancelled_no_refund' => 'Your booking has been cancelled. Under the accepted non-refundable terms, no refund applies.',
            'cancelled_refund_declined' => 'Your booking has been cancelled.',
            'cancelled_unpaid' => 'Your booking has been cancelled. No payment was taken, so no refund applies.',
            'cancelled_payment_deadline' => 'Your booking was cancelled because it was not paid by the payment deadline. No payment was taken, so no refund applies.',
            'rejected' => 'Your cancellation request was declined. The booking remains confirmed.',
        ][$fields['outcome'] ?? ''] ?? null;
    @endphp
    @if($outcomeText)<p>{{ $outcomeText }}</p>@endif
    @if(($fields['cancellation_type'] ?? null) !== null)<p><strong>{{ $fields['cancellation_type'] }}</strong></p>@endif
    @if($fields['requires_acceptance'] ?? false)
        <p>Open the booking, review the updated cancellation terms and accept them to proceed.</p>
    @endif
    <dl>
        @if(($fields['company_name'] ?? null) !== null)<dt>Company</dt><dd>{{ $fields['company_name'] }}</dd>@endif
        @foreach(['hotel'=>'Hotel','check_in'=>'Check-in','check_out'=>'Check-out','free_until'=>'Free cancellation until','deadline'=>'Royal cancellation deadline (UTC)','status'=>'Cancellation status'] as $key => $title)
            @if(($fields[$key] ?? null) !== null)<dt>{{ $title }}</dt><dd>{{ str_replace('_', ' ', $fields[$key]) }}</dd>@endif
        @endforeach
        @foreach(['customer_total'=>'Booking total','customer_cancellation_charge'=>'Cancellation charge','customer_refund_amount'=>'Refund amount'] as $key => $title)
            @if(($fields[$key] ?? null) !== null && ($fields['currency'] ?? null) !== null)
                <dt>{{ $title }}</dt><dd>{{ $fields['currency'] }} {{ $fields[$key] }}</dd>
            @endif
        @endforeach
    </dl>
    <p>For help with this booking, contact Royal Vacation support.</p>
</body></html>
