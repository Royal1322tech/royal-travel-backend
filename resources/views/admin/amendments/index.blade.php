@extends('admin.layouts.app')
@section('title', 'Booking Amendments')
@section('content')
<h1>Booking Amendments</h1>
<table class="table">
    <thead><tr><th>Request</th><th>Booking</th><th>Status</th><th>Submitted</th></tr></thead>
    <tbody>
    @foreach($records as $record)
        <tr>
            <td><a href="{{ route('admin.amendments.show', $record->id) }}">{{ $record->id }}</a></td>
            <td><a href="{{ route('admin.bookings.show', $record->booking_id) }}">{{ $record->booking_id }}</a></td>
            <td>{{ $record->status }}</td><td>{{ $record->created_at }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
{{ $records->links() }}
@endsection
