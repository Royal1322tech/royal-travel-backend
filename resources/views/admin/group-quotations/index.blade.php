@extends('admin.layouts.app')
@section('title','Group Quotations')
@section('content')
@include('admin.group-quotations.style')
<div class="gq"><h1>Group Quotations</h1><p>Review group travel requests from the website.</p>
<div class="gq-grid">@foreach(['Total'=>collect($counts)->sum(),'New'=>$counts['new']??0,'In Review'=>$counts['in_review']??0,'Completed'=>$counts['completed']??0] as $label=>$count)<div class="gq-card">{{ $label }}<h2>{{ $count }}</h2></div>@endforeach</div>
<form class="gq-card" method="GET"><input name="q" value="{{ request('q') }}" placeholder="Search request, company or destination"><select name="status"><option value="">All statuses</option>@foreach($statuses as $status)<option value="{{ $status }}" @selected(request('status')===$status)>{{ ucfirst(str_replace('_',' ',$status)) }}</option>@endforeach</select> <button>Filter</button> <a href="{{ route('admin.group-quotations.index') }}">Reset</a></form>
<div class="gq-card" style="overflow:auto"><table><thead><tr>@foreach(['Reference','Agency / Contact','Destination','Travel dates','Passengers / Rooms','Services','Status','Submitted','Action'] as $h)<th>{{ $h }}</th>@endforeach</tr></thead><tbody>@forelse($rows as $row)<tr><td>{{ $row->request_no }}</td><td>{{ $row->agency_company }}<br>{{ $row->name }}</td><td>{{ $row->destination }}</td><td>{{ $row->travel_start_date }} – {{ $row->travel_end_date }}</td><td>{{ $row->passengers }} / {{ $row->rooms_needed }}</td><td>{{ $row->requested_services }}</td><td>{{ ucfirst(str_replace('_',' ',$row->status)) }}</td><td>{{ $row->created_at }}</td><td><a href="{{ route('admin.group-quotations.show',$row->id) }}">Review</a></td></tr>@empty<tr><td colspan="9">No requests found.</td></tr>@endforelse</tbody></table>{{ $rows->links() }}</div></div>
@endsection
