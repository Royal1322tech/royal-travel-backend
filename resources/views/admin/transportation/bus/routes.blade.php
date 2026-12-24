@extends('admin.transportation.commercial.layout')
@section('title','Routes & Stops')
@section('commercial-breadcrumb','Routes & Stops')
@section('commercial-content')
<div class="tr-head"><div><h1>Routes & Stops</h1><p>Create ordered stop templates for scheduled passenger departures.</p></div><a class="tr-btn" href="{{ route('admin.transportation.bus.departures') }}">Scheduled Trips</a></div>
@php $can=app(\App\Modules\Identity\Services\PermissionService::class)->adminCan(auth()->user(),'transportation.bus.manage'); @endphp
@if($can)<div class="tr-card"><h2>New Route</h2><form method="POST" action="{{ route('admin.transportation.bus.routes.store') }}">@csrf
 <div class="tr-grid"><label class="tr-field">Route name<input name="name" required maxlength="160"></label><label class="tr-field">Country code<input name="country_code" required minlength="2" maxlength="2" placeholder="EG"></label></div>
 <div id="bus-stops">@for($i=0;$i<2;$i++)<div class="tr-grid bus-stop"><label class="tr-field">City<input name="stops[{{ $i }}][city]" required maxlength="120"></label><label class="tr-field">Station / pickup address<input name="stops[{{ $i }}][address]" required maxlength="500"></label></div>@endfor</div>
 <button type="button" id="bus-add-stop" class="tr-btn">Add stop</button> <button type="button" id="bus-remove-stop" class="tr-btn">Remove last stop</button> <button class="tr-btn primary">Save route</button>
 </form></div>
 <script>
 (()=>{const list=document.getElementById('bus-stops'); const add=document.getElementById('bus-add-stop'); const remove=document.getElementById('bus-remove-stop');
 add.addEventListener('click',()=>{const i=list.children.length;if(i>=20)return;const node=list.lastElementChild.cloneNode(true);const fields=node.querySelectorAll('input');fields[0].name='stops['+i+'][city]';fields[1].name='stops['+i+'][address]';fields.forEach(f=>f.value='');list.appendChild(node);});
 remove.addEventListener('click',()=>{if(list.children.length>2)list.lastElementChild.remove();});})();
 </script>
@endif
@forelse($routes as $route)<div class="tr-card"><div class="tc-row"><h2>{{ $route->name }} · {{ $route->country_code }}</h2><a class="tr-btn" href="{{ route('admin.transportation.bus.departures',['route_id'=>$route->id]) }}">Schedule departure</a></div>
 <ol>@foreach(json_decode($route->stops,true) as $stop)<li>{{ $stop['city'] }} — {{ $stop['address'] }}</li>@endforeach</ol></div>
@empty<div class="tr-card">No routes created.</div>@endforelse
{{ $routes->links() }}
@endsection
