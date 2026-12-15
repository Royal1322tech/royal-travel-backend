<?php
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use App\Services\Finance\BankTopupService;
Route::prefix('b2b/wallet-topups')->middleware(['auth:sanctum','b2b.api.permission:bookings.create','throttle:20,1'])->group(function(){
 Route::get('/bank-accounts',function(Request $r){BankTopupService::enabled();$d=$r->validate(['currency'=>'sometimes|required|in:USD,EGP,SAR']);return DB::table('rt_bank_accounts')->where('is_active',true)->where('currency',$d['currency']??'USD')->get();});
 Route::post('/instructions',function(Request $r,BankTopupService $s){BankTopupService::enabled();$d=$r->validate(['bank_account_id'=>'required|integer','booking_id'=>'nullable|uuid','currency'=>'sometimes|required|in:USD,EGP,SAR','amount_cents'=>'required|integer|min:1|max:100000000','request_key'=>'required|string|max:100']);return $s->instructions($r->attributes->get('authenticated_company_id'),$r->user()->id,$d);});
 Route::post('/{id}/submit', function(Request $r, string $id) {
    BankTopupService::enabled();
    $r->validate(['accept_price'=>'required|accepted','receipt'=>'required|file|image|mimes:jpg,jpeg,png,webp|max:5120']);
    $path = null;
    try {
        return DB::transaction(function() use ($r,$id,&$path) {
            $q = DB::table('rt_wallet_topup_requests')->where('id',$id)
                ->where('company_id',$r->attributes->get('authenticated_company_id'))
                ->where('user_id',$r->user()->id);
            $row = $q->lockForUpdate()->firstOrFail();
            if ($row->status === 'instructions') {
                abort_unless(
    \Illuminate\Support\Carbon::parse($row->expires_at)->isFuture(),
    410,
    'Bank transfer instructions expired.'
);
                $file = $r->file('receipt');
                $path = $file->storeAs('bank-transfer-receipts', Str::uuid().'.'.$file->extension(), 'local');
                abort_unless($path, 503, 'Receipt storage unavailable.');
                $q->update(['receipt_path'=>$path,'status'=>'pending','submitted_at'=>now(),'client_ip'=>$r->ip(),'updated_at'=>now()]);
            }
            $result = $q->first();
            $result->has_receipt = !empty($result->receipt_path);
            unset($result->receipt_path);
            return response()->json($result);
        });
    } catch (\Throwable $e) {
        if ($path) Storage::disk('local')->delete($path);
        throw $e;
    }
 })->whereUuid('id');
 Route::get('/{id}',function(Request $r,string $id){BankTopupService::enabled();$result = DB::table('rt_wallet_topup_requests')->where('id',$id)->where('company_id',$r->attributes->get('authenticated_company_id'))->where('user_id',$r->user()->id)->firstOrFail(); $result->has_receipt = !empty($result->receipt_path); unset($result->receipt_path); return response()->json($result);})->whereUuid('id');
});
