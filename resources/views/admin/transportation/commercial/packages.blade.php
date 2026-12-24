@extends('admin.transportation.commercial.layout')
@section('title','Rental Packages')
@section('commercial-breadcrumb','Rental Packages')
@section('commercial-content')
<div class="tr-head"><div><h1>Rental Packages</h1><p>Configure Book Your Car rental durations. No automatic rental price is required.</p></div><a class="tr-btn" href="{{ route('admin.transportation.commercial.rental.index') }}">Book Your Car</a></div>
<div class="tr-card">
 <details open><summary><strong>Add rental package</strong></summary>
  <form method="POST" action="{{ route('admin.transportation.commercial.packages.store') }}" style="margin-top:14px">@csrf
   @include('admin.transportation.commercial.package-fields',['package'=>null])
   <div class="tr-form-footer"><button class="tr-btn primary">Create Package</button></div>
  </form>
 </details>
</div>
<div class="tr-card"><h2>Configured packages</h2>
 <div class="tc-rate-list">
 @forelse($packages as $package)
   <details class="tc-rate-row">
    <summary><strong>{{ $package->name_en }} / {{ $package->name_ar }}</strong> <span class="tc-pill {{ $package->duration_type }}">{{ $package->duration_type==='fixed'?($package->duration_minutes.' minutes'):($package->min_duration_minutes.'–'.$package->max_duration_minutes.' minutes') }}</span> <span class="tc-status {{ $package->is_active?'completed':'cancelled' }}">{{ $package->is_active?'Active':'Inactive' }}</span></summary>
    <form method="POST" action="{{ route('admin.transportation.commercial.packages.update',$package->id) }}" style="margin-top:15px">@csrf @method('PUT')
     @include('admin.transportation.commercial.package-fields',['package'=>$package])
     <div class="tr-form-footer"><button class="tr-btn primary">Save changes</button></div>
    </form>
   </details>
 @empty <p class="tr-muted">No packages configured. Create your first duration above. Only active packages appear on the website.</p>@endforelse
 </div>
 <div class="tr-pagination">{{ $packages->links() }}</div>
</div>
@endsection
@push('scripts')
<script>
document.querySelectorAll('.tc-package-fields').forEach(group=>{const type=group.querySelector('[data-tc-duration-type]');const sync=()=>{for(const item of group.querySelectorAll('[data-tc-fixed],[data-tc-range]')){const show=item.hasAttribute('data-tc-fixed')?type.value==='fixed':type.value!=='fixed';item.hidden=!show;item.style.display=show?'':'none';item.querySelector('input').disabled=!show;item.querySelector('input').required=show;}};type.addEventListener('change',sync);sync();});
</script>
@endpush
