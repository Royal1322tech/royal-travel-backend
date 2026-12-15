@extends('admin.layouts.app')
@section('title','Bank Accounts')
@section('content')
<h1 class="text-2xl font-bold">Bank Accounts</h1><p>Manage USD, EGP and SAR bank accounts. Saving an account does not credit wallets or confirm bookings.</p>
@if(!config('bank_topup.enabled') || app()->environment('production') || config('services.ratehawk.environment') !== 'sandbox')
<p role="status">Sandbox wallet top-ups are disabled. Submission, approval, wallet credit and booking resume are unavailable.</p>
@endif
@if(session('success'))<p role="status">{{ session('success') }}</p>@endif
@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
@foreach($banks->concat([null]) as $bank)
<form method="POST" action="{{ route('admin.bank-accounts.save',$bank?->id ? ['id'=>$bank->id] : []) }}" style="background:white;padding:20px;margin:16px 0;border-radius:14px">@csrf
<h2>{{ $bank ? 'Edit account' : 'Add account' }}</h2>
@foreach(['bank_name','account_name','account_number','iban'] as $field)<label style="display:block;margin:10px 0">{{ ucfirst(str_replace('_',' ',$field)) }}<input style="display:block;width:100%;border:1px solid #ddd;padding:10px" required name="{{ $field }}" value="{{ $bank?->$field }}"></label>@endforeach
<label style="display:block;margin:10px 0">Currency<select name="currency" required style="display:block;width:100%;border:1px solid #ddd;padding:10px">@foreach(['USD','EGP','SAR'] as $currency)<option value="{{ $currency }}" @selected(($bank?->currency ?? 'USD') === $currency)>{{ $currency }}</option>@endforeach</select></label>
<input type="hidden" name="is_active" value="0"><label><input type="checkbox" name="is_active" value="1" @checked($bank?->is_active)> Active</label><button style="background:#02143c;color:white;padding:10px;margin:10px">Save</button></form>@endforeach
@endsection
