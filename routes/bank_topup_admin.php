<?php
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use App\Services\Finance\BankTopupService;
Route::prefix('admin/wallet-topups')->name('admin.wallet-topups.')->middleware(['auth','admin.permission:wallet_topups.view'])->group(function(){
 Route::get('/',function(){BankTopupService::enabled();return view('admin.wallet-topups.index',['rows'=>DB::table('rt_wallet_topup_requests as t')->join('users as u','u.id','=','t.user_id')->leftJoin('rt_bookings as b','b.id','=','t.booking_id')->select('t.*','u.name','u.email','b.booking_no')->where('t.status','!=','instructions')->orderByDesc('t.created_at')->paginate(25)]);})->name('index');
 Route::get('/{id}/receipt', function(string $id) {
    BankTopupService::enabled();
    $row = DB::table('rt_wallet_topup_requests')->where('id',$id)->firstOrFail();
    abort_unless($row->receipt_path && Storage::disk('local')->exists($row->receipt_path),404);
    return Storage::disk('local')->response($row->receipt_path, null, ['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
 })->whereUuid('id')->name('receipt');
 Route::post('/{id}/review',function(Request $r,string $id,BankTopupService $s){BankTopupService::enabled();$d=$r->validate(['decision'=>'required|in:approve,reject','reason'=>'required_if:decision,reject|nullable|string|max:2000']);$s->review($id,$r->user()->id,$d['decision']==='approve',$d['reason']??null);return back()->with('success','Decision recorded.');})->whereUuid('id')->middleware(['admin.permission:wallet_topups.manage','throttle:10,1'])->name('review');
});
Route::prefix('admin/bank-accounts')->name('admin.bank-accounts.')
    ->middleware(['auth', 'admin.permission:bank_accounts.manage'])->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\BankAccountController::class, 'index'])->name('index');
        Route::post('/{id?}', [\App\Http\Controllers\Admin\BankAccountController::class, 'save'])
            ->whereNumber('id')->name('save');
    });
