@extends('admin.layouts.app')
@section('title','Bank Accounts')
@section('content')
<h1 class="text-2xl font-bold">Bank Accounts</h1>
<p>Manage bank records. Saving a record does not credit wallets or confirm bookings. Only confirmed USD accounts are available for funding. EGP settlement is unavailable.</p>
@if(!config('bank_transfer.enabled'))
<p role="status">Bank transfer funding is disabled. Submission, approval, wallet credit and booking resume are unavailable.</p>
@endif
@if(session('success'))<p role="status">{{ session('success') }}</p>@endif
@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
@foreach($banks->concat([null]) as $bank)
<form method="POST" action="{{ route('admin.bank-accounts.save',$bank?->id ? ['id'=>$bank->id] : []) }}" style="background:white;padding:20px;margin:16px 0;border-radius:14px">
@csrf
<h2>{{ $bank ? 'Edit account' : 'Add account' }}</h2>
@foreach(['bank_name','account_name','account_number','iban','swift'] as $field)
<label style="display:block;margin:10px 0">{{ ucfirst(str_replace('_',' ',$field)) }}
<input style="display:block;width:100%;border:1px solid #ddd;padding:10px" @required(!in_array($field,['iban','swift'])) name="{{ $field }}" value="{{ $bank?->$field }}"></label>
@endforeach
@if($bank && !\App\Services\Finance\BankTransferFunding::validSwift($bank->swift))
<p role="alert">Supplied SWIFT format is invalid. Business confirmation is required. The supplied value is preserved above.</p>
@endif
<label>Currency <select name="currency">@foreach(['USD','EGP'] as $currency)<option @selected(($bank?->currency ?? 'USD') === $currency)>{{ $currency }}</option>@endforeach</select></label>
<input type="hidden" name="details_confirmed" value="0">
<label><input type="checkbox" name="details_confirmed" value="1" @checked($bank?->details_confirmed)> Bank details independently confirmed by the business</label>
<input type="hidden" name="is_active" value="0">
<label><input type="checkbox" name="is_active" value="1" @checked($bank?->is_active)> Active for funding</label>
<button style="background:#02143c;color:white;padding:10px;margin:10px">Save</button>
</form>
@endforeach
@endsection
