@extends('b2b.company-portal.layout')

@section('title', 'Booking Details')

@section('content')
@include('shared.offline-booking')
@include('shared.booking-special-requests')


<style>

    .detail-panel {
        background: #fff;
        border: 1px solid #e1e6ef;
        border-radius: 12px;
        padding: 24px;
        margin-bottom: 24px;
    }

    .detail-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
        gap: 24px;
    }

    .detail-label {
        color: #64748b;
        font-size: 13px;
        margin-bottom: 8px;
    }

    .detail-value {
        color: #10254b;
        font-size: 16px;
        font-weight: 600;
    }

    .guest-table {
        width: 100%;
        border-collapse: collapse;
    }

    .guest-table th {
        background: #f5f7fb;
        text-align: left;
        padding: 14px;
        color: #64748b;
    }

    .guest-table td {
        padding: 15px;
        border-bottom: 1px solid #edf0f5;
    }

    .back-link {
        color: #10254b;
        text-decoration: none;
        font-weight: 600;
    }

</style>

<div style="margin-bottom:24px">

    <a class="back-link"
       href="{{ route('company-portal.bookings.index') }}">

        &larr; Back to Bookings

    </a>

    <h1>Booking Details</h1>

    <p style="color:#64748b">
        {{ $booking->booking_no }}
    </p>

</div>

<section class="detail-panel">

    <h2 style="margin-top:0">Booking Information</h2>

    <div class="detail-grid">

        <div>
            <div class="detail-label">Booking Reference</div>
            <div class="detail-value">{{ $booking->booking_no }}</div>
        </div>

        <div>
            <div class="detail-label">Order Reference</div>
            <div class="detail-value">{{ $booking->order_no }}</div>
        </div>

        <div>
            <div class="detail-label">Status</div>

            <div class="detail-value">
                {{ ucfirst(str_replace('_', ' ', $booking->status)) }}
            </div>
        </div>

        <div>
            <div class="detail-label">Booked By</div>

            <div class="detail-value">
                {{ $booking->employee_name ?? 'Unknown user' }}
            </div>
        </div>

        <div>
            <div class="detail-label">Created At</div>
            <div class="detail-value">{{ $booking->created_at }}</div>
        </div>

        <div>
            <div class="detail-label">Confirmed At</div>

            <div class="detail-value">
                {{ $booking->confirmed_at ?? '—' }}
            </div>
        </div>

    </div>

</section>

<section class="detail-panel">

    <h2 style="margin-top:0">Hotel Information</h2>

    <div class="detail-grid">

        <div>
            <div class="detail-label">Hotel Name</div>

            <div class="detail-value">
                {{ $booking->hotel_name ?? 'Hotel unavailable' }}
            </div>
        </div>

        <div>
            <div class="detail-label">Destination</div>

            <div class="detail-value">
                {{ $booking->city_name ?? '—' }}
                {{ $booking->country_code ?? '' }}
            </div>
        </div>

        <div>
            <div class="detail-label">Check-in</div>
            <div class="detail-value">{{ $booking->check_in ?? '—' }}</div>
        </div>

        <div>
            <div class="detail-label">Check-out</div>
            <div class="detail-value">{{ $booking->check_out ?? '—' }}</div>
        </div>

        <div>
            <div class="detail-label">Number of Rooms</div>
            <div class="detail-value">{{ $booking->rooms_count ?? '—' }}</div>
        </div>

    </div>

</section>

<section class="detail-panel">

    <h2 style="margin-top:0">Guests</h2>

    <div style="overflow-x:auto">

        <table class="guest-table">

            <thead>
                <tr>
                    <th>Guest Name</th>
                    <th>Type</th>
                    <th>Nationality</th>
                    <th>Room Index</th>
                    <th>Lead Guest</th>
                </tr>
            </thead>

            <tbody>

                @forelse($guests as $guest)

                    <tr>

                        <td>
                            {{ $guest->first_name }}
                            {{ $guest->last_name }}
                        </td>

                        <td>
                            {{ ucfirst($guest->guest_type) }}
                        </td>

                        <td>
                            {{ $guest->nationality_code ?? '—' }}
                        </td>

                        <td>
                            {{ $guest->room_index ?? '—' }}
                        </td>

                        <td>
                            {{ $guest->is_lead ? 'Yes' : 'No' }}
                        </td>

                    </tr>

                @empty

                    <tr>
                        <td colspan="5"
                            style="text-align:center;color:#64748b">

                            No guest records found.

                        </td>
                    </tr>

                @endforelse

            </tbody>

        </table>

    </div>

</section>

<section class="detail-panel">

    <h2 style="margin-top:0">Booking Price</h2>

    <div class="detail-label">
        {{ $payment['mode'] === 'pay_later' && $payment['status'] !== 'paid' ? 'Booking Total (not paid)' : 'Agency Purchase Price (charged to company wallet)' }}
    </div>

    <div style="font-size:30px;font-weight:700">

        @if($booking->approved_total !== null)

            {{ $booking->currency }}
            {{ number_format((float) $booking->approved_total, 2) }}

        @else

            Not available

        @endif

    </div>

    @if($payment['mode'] === 'pay_later')
        <p><strong>{{ match(true) {
            $payment['status'] === 'paid' => 'Paid',
            $payment['cancellation_state'] === 'under_verification' => 'Cancellation under verification',
            $payment['cancellation_state'] === 'completed' => 'Closed without payment',
            $payment['under_review'] => 'Payment paused for Royal review',
            default => 'Payment due before '.\Carbon\Carbon::parse($payment['deadline_at'])->format('j M Y, H:i').' UTC',
        } }}</strong></p>
        @if($payment['status'] !== 'paid')<p>Invoice and voucher are available after payment.</p>@endif
    @endif

    <p style="color:#64748b;font-size:13px">
        Stored booking price. No payment operations are available.
    </p>

</section>

<section class="detail-panel">
    <h2>Cancellation and agency wallet refund</h2>
    <p>{{ $cancellationPolicy['message'] }}</p>
    @if($cancellationPolicy['free_cancellation_until'])
        <p>Royal cancellation deadline (UTC) {{ $cancellationPolicy['free_cancellation_until'] }}</p>
    @endif
    @if($cancellation)
        <p>Cancellation {{ $payment['cancellation_state'] === 'under_verification' ? 'under verification' : str_replace('_', ' ', $cancellation['status']) }} · Refund {{ str_replace('_', ' ', $cancellation['refund_status'] ?? 'not recorded') }}</p>
        @foreach(['approved_refund_cents' => 'Approved agency wallet refund', 'settled_refund_cents' => 'Settled agency wallet refund'] as $key => $label)
            @if($cancellation[$key] !== null)<p>{{ $label }} · {{ $cancellation['currency'] }} {{ number_format($cancellation[$key] / 100, 2) }}</p>@endif
        @endforeach
        @switch($cancellation['next_action'])
            @case('accept_updated_terms')
                <p>Review and accept the current terms to continue.</p>
                @break
            @case('royal_cancellation_review')
                <p>Royal is reviewing your cancellation. The booking stays active until cancellation is confirmed.</p>
                @break
            @case('royal_refund_review')
                <p>Royal is reviewing the agency wallet refund.</p>
                @break
            @case('royal_refund_recovery')
                <p>Royal needs to review the agency wallet settlement before it can be retried.</p>
                @break
        @endswitch
    @endif
    @if($canCancelBooking && in_array($booking->status,['pending','confirmed'],true) && (!$cancellation || $cancellation['status'] === 'awaiting_acceptance'))
        <form method="POST" action="{{ route('company-portal.bookings.cancellation-preview', $booking->id) }}">
            @csrf
            <button type="submit">Refresh cancellation terms</button>
        </form>
    @endif
    @if($canCancelBooking && $cancellationPolicy['can_request_cancellation'] && (!$cancellation || $cancellation['status'] === 'awaiting_acceptance'))
        <form method="POST" action="{{ route('company-portal.bookings.cancel', $booking->id) }}">
            @csrf
            <input type="hidden" name="preview_token" value="{{ $cancellationPolicy['preview_token'] }}">
            <label>Reason <input name="reason" required maxlength="1000"></label>
            <label><input type="checkbox" name="accept_cancellation_terms" value="1" required> I accept the cancellation terms shown above.</label>
            @if($cancellationPolicy['type'] === 'non_refundable')
                <label><input type="checkbox" name="accept_non_refundable" value="1" required> I accept that the booking is non-refundable.</label>
            @endif
            <button type="submit">Request cancellation</button>
        </form>
    @endif
</section>

@endsection