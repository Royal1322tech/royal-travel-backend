@extends('admin.layouts.app')
@section('title','Edit Booking')
@section('content')
<style>.be{max-width:900px;margin:auto;color:#02143c}.be section{background:white;border:1px solid #e6e9ef;border-radius:12px;padding:24px;margin:16px 0}.be-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px}.be label{display:grid;gap:8px}.be input{padding:12px;border:1px solid #dce0e5;border-radius:8px;font:inherit}.be button{background:#b7731e;color:white;border:0;padding:12px 20px;border-radius:8px;cursor:pointer}.be a{color:#80521c}.be p{color:#667085}</style>
<div class="be"><a href="{{ route('admin.bookings.show',$booking->id) }}">Back to booking</a><h1>Edit Booking</h1><p>{{ $booking->booking_no }} · Draft</p>
@foreach($errors->all() as $error)<p role="alert" style="color:#b42318">{{ $error }}</p>@endforeach
<form method="POST" action="{{ route('admin.bookings.update',$booking->id) }}">@csrf @method('PATCH')<input type="hidden" name="version" value="{{ $booking->version }}">
<section><h2>Contact information</h2><div class="be-grid"><label>Email<input type="email" name="email" required value="{{ old('email',$email) }}"></label><label>Phone<input type="tel" name="phone" required value="{{ old('phone',$phone) }}"></label></div></section>
<section><h2>Guests</h2>@foreach($guests as $guest)<p>Guest {{ $loop->iteration }} · {{ $guest->guest_type }}</p><div class="be-grid"><label>First name<input required name="guests[{{ $guest->id }}][first_name]" value="{{ old('guests.'.$guest->id.'.first_name',$guest->first_name) }}"></label><label>Last name<input required name="guests[{{ $guest->id }}][last_name]" value="{{ old('guests.'.$guest->id.'.last_name',$guest->last_name) }}"></label></div>@endforeach</section>
<p>Hotel, dates, occupancy and price require a new search and prebook. They cannot be changed here.</p><button type="submit">Save changes</button> <a href="{{ route('admin.bookings.show',$booking->id) }}">Cancel</a></form></div>
@endsection
