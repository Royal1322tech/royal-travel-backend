@extends('admin.layouts.app')
@section('styles')
@include('admin.transportation.style')
@include('admin.transportation.commercial.style')
@endsection
@section('content')
<div class="tr-wrap tc-wrap">
  <nav class="tr-breadcrumb" aria-label="Breadcrumb"><a href="{{ route('admin.dashboard') }}">Admin</a><span>›</span><span>Transport Services</span><span>›</span><span>@yield('commercial-breadcrumb','Management')</span></nav>
  @if(session('success'))<div class="tr-flash" role="status">{{ session('success') }}</div>@endif
  @if($errors->any())<div class="tr-flash error" role="alert"><strong>Please check the following:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
  @yield('commercial-content')
</div>
@endsection
