<?php
namespace App\Http\Controllers\Api\V1\B2B\Bookings;

use App\Http\Controllers\Controller;
use App\Modules\Bookings\Models\SupplierBookingAttempt;
use App\Services\Bookings\BookingCheckoutQuote;
use App\Services\Hotels\RateHawkBookingOrchestrator;
use App\Services\Hotels\RateHawkSandboxScenario;
use Illuminate\Validation\Rule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

final class BookingConfirmationController extends Controller
{
    private function booking(Request $request, string $id): object
    {
        $company = $request->attributes->get('authenticated_company_id');
        abort_unless(is_string($company) && Str::isUuid($company),403);
        abort_unless(Str::isUuid($id),404);
        return DB::table('rt_bookings')->where('id',$id)->where('company_id',$company)->where('channel','b2b')->where('service_type','hotel')->first() ?? abort(404);
    }
    private function payment(Request $request, string $id): array
    {
        return app(\App\Services\Bookings\Deferred\DeferredPayments::class)->project($id,(int)$request->user()->getAuthIdentifier());
    }
    /** Explicit Pay for a confirmed pay later booking. Creator only; amount and currency are the frozen ones. */
    public function pay(Request $request, string $booking)
    {
        $b=$this->booking($request,strtolower($booking));
        $user=(int)$request->user()->getAuthIdentifier();
        abort_unless(DB::table('rt_orders')->where('id',$b->order_id)->where('company_id',$b->company_id)->where('created_by',$user)->exists(),404);
        $result=app(\App\Services\Bookings\Deferred\DeferredPayments::class)->pay($b->id,$user);
        return response()->json(['data'=>['booking_id'=>$result['booking_id'],'payment'=>$result['payment']]])->header('Cache-Control','no-store');
    }
    private function attempt(string $id): ?object
    {
        return DB::table('rt_supplier_booking_attempts')->where('booking_id',$id)->where('operation','ratehawk_hotel_booking')->first();
    }
    /**
     * Prebook expired. If funds are held but Finish was never claimed (prepared or
     * form_ready), no supplier booking can exist: abandon and release. Otherwise
     * nothing is released.
     */
    private function expire(RateHawkBookingOrchestrator $flow, string $booking): never
    {
        $a=$this->attempt($booking);
        if ($a && in_array($a->state,['prepared','form_ready'],true)) {
            $deferred = \App\Services\Bookings\Deferred\DeferredPayments::exists($booking);
            $flow->abandonBeforeFinish($booking);
            abort_if($deferred,410,'Prebook expired before the supplier booking was submitted. No payment was taken; create a new draft.');
            abort(410,'Prebook expired before the supplier booking was submitted. Held funds were released; create a new draft.');
        }
        abort(410,'Prebook expired.');
    }

    public function status(Request $request, string $booking)
    {
        $b=$this->booking($request,$booking);
        if (($b->source ?? null)==='offline') {
            $offline=app(\App\Services\Offline\OfflineBooking::class);
            $offline->owned($booking,$b->company_id,$request->user()->id);
            return response()->json($offline->status($booking))->header('Cache-Control','no-store');
        }
        $a=$this->attempt($booking);
        $data = ['booking_id'=>$booking,'status'=>$b->status,'confirmation_state'=>SupplierBookingAttempt::clientState($a->state ?? null),'confirmed_at'=>$b->confirmed_at,'payment'=>$this->payment($request,$booking)];
        if ($checkout = BookingCheckoutQuote::find($booking)) {
            $data['checkout'] = BookingCheckoutQuote::publicData($checkout);
        }
        return response()->json($data)->header('Cache-Control','no-store');
    }
    public function confirm(Request $request, string $booking, RateHawkBookingOrchestrator $flow)
    {
        $scoped=$this->booking($request,$booking);
        if (($scoped->source ?? null)==='offline') {
            app(\App\Services\Offline\OfflineBooking::class)->owned($booking,$scoped->company_id,$request->user()->id);
            abort(409,'OFFLINE_ADMIN_CONFIRMATION_REQUIRED');
        }
        abort_unless(config('services.ratehawk.environment')==='sandbox' && config('services.ratehawk.allow_sandbox_finish')===true,403,'Sandbox confirmation disabled.');
        if ($request->has('certification_scenario')) {
            abort_unless(RateHawkSandboxScenario::verifiedSandbox()
                && config('services.ratehawk.certification_scenarios') === true
                && in_array((string) $request->user()->getAuthIdentifier(), config('services.ratehawk.certification_operator_ids'), true),
                403, 'Sandbox scenario selection is restricted.');
        }
        $request->validate([
            'accept_price' => ['required', 'accepted'],
            'partner_order_id' => ['missing'],
            'certification_scenario' => ['sometimes', 'required', 'string', Rule::enum(RateHawkSandboxScenario::class)],
        ]);
        $scenario = $request->enum('certification_scenario', RateHawkSandboxScenario::class);
        $lock=Cache::lock('b2b-confirm:'.$booking,300);
        abort_unless($lock->get(),409,'Confirmation in progress.');
        try {
            $b=$this->booking($request,$booking); $a=$this->attempt($booking);
            abort_if($a && $scenario && !$scenario->matches((string) $a->request_key), 409, 'Supplier attempt already prepared.');
            if ($b->status==='confirmed' || ($b->status==='failed' && $a?->state==='failed')) return $this->status($request,$booking);
            if ($a && in_array($a->state,['finish_unknown','processing','confirmation_received','failure_received'],true)) {
                $flow->reconcile($booking); return $this->status($request,$booking);
            }
            abort_unless($b->status==='draft' && (!$a || in_array($a->state,['prepared','form_ready'],true)),409,'Manual review required.');
            $offer=DB::table('rt_ratehawk_booking_offer_contexts')->where('booking_id',$booking)->first();
            $price=DB::table('rt_booking_price_snapshots')->where('booking_id',$booking)->orderByDesc('version')->first();
            $hotel=DB::table('rt_hotel_booking_details')->where('booking_id',$booking)->first();
            $contact=DB::table('rt_booking_supplier_contacts')->where('booking_id',$booking)->first();
            abort_unless($offer && $price && $hotel && $contact && $offer->environment === 'sandbox'
                && $b->currency === 'USD' && $price->currency === 'USD' && $offer->currency === 'USD'
                && $offer->prebook_hash === $hotel->supplier_offer_ref && str_starts_with($offer->prebook_hash, 'p-')
                && $price->supplier_cost !== null && $price->admin_markup !== null && $b->approved_total !== null
                && bccomp($offer->supplier_cost, $price->supplier_cost, 6) === 0, 409, 'Invalid booking context.');
            $walletPrice = bcadd($price->supplier_cost, $price->admin_markup, 6);
            if ($b->selling_price_wallet) {
                abort_unless($price->company_markup !== null && $price->customer_total !== null, 409, 'Invalid selling price.');
                $walletPrice = bcadd($walletPrice, $price->company_markup, 6);
                abort_unless(bccomp($walletPrice, $price->customer_total, 6) === 0, 409, 'Invalid selling price.');
            }
            abort_unless(bccomp($walletPrice, $b->approved_total, 6) === 0, 409, 'Invalid wallet price.');
            if ($checkout = BookingCheckoutQuote::find($booking)) {
                abort_unless(bccomp((string) $checkout->wallet_amount_minor, bcmul($walletPrice, '100', 0), 0) === 0
                    && bccomp(bcdiv((string) $checkout->wallet_amount_minor, '100', 2), $walletPrice, 6) === 0,
                    409, 'Checkout quote no longer matches the approved wallet price.');
            }
            $at=\Illuminate\Support\Carbon::parse($offer->prebook_verified_at);
            if ($at->isFuture() || $at->lte(now()->subMinutes(10))) { $this->expire($flow,$booking); }
            abort_unless(DB::table('rt_suppliers')->where('id',$b->supplier_id)->where('code','RATEHAWK')->where('adapter_code','RATEHAWK')->where('status','active')->exists(),409,'Supplier unavailable.');
            // RateHawk emails (with the supplier net price) go only to the Royal-owned notification mailbox.
            $supplierEmail = \App\Services\Hotels\RateHawkBookingService::notificationEmail();
            $phone = Crypt::decryptString($contact->phone_encrypted);
            $resaleAmount = bcadd((string) $b->approved_total, '0', 2);
            abort_unless(bccomp($resaleAmount, '1.00', 2) >= 0, 409, 'Invalid supplier resale price.');
            $rooms=[];
            foreach(DB::table('rt_booking_guests')->where('booking_id',$booking)->orderBy('room_index')->get() as $g) {
                abort_unless($g->room_index!==null,409,'Missing room assignment.');
                $guest=['first_name'=>$g->first_name,'last_name'=>$g->last_name,'is_child'=>$g->guest_type==='child'];
                if ($guest['is_child']) { abort_unless($g->age!==null,409,'Missing child age.'); $guest['age']=(int)$g->age; }
                if ($g->gender!==null) $guest['gender']=$g->gender;
                $rooms[(int)$g->room_index]['guests'][]=$guest;
            }
            abort_unless(count($rooms)===(int)$hotel->rooms_count && array_keys($rooms)===range(0,count($rooms)-1),409,'Invalid rooms.');
            if (!$a) { $flow->prepare($booking, $scenario); $a=$this->attempt($booking); }
            if ($a->state==='prepared') { $form=$flow->createForm($booking,$offer->prebook_hash,$request->ip()); }
            else { $stored=DB::table('rt_ratehawk_booking_forms')->where('attempt_id',$a->id)->first(); abort_unless($stored,409,'Manual form recovery required.'); $form=json_decode(Crypt::decryptString($stored->response_encrypted),true,512,JSON_THROW_ON_ERROR); }
            if ($at->lte(now()->subMinutes(10))) { $this->expire($flow,$booking); }
            $flow->startBooking($booking, $form, $rooms, $supplierEmail, $phone, resaleAmount: $resaleAmount);
            $flow->reconcile($booking);
            return $this->status($request,$booking);
        } catch (\App\Exceptions\DeferredPaymentException $e) {
            // Nothing was sent to Finish: release the attempt so a new quote can be chosen. Never falls back to Pay now.
            if (in_array($this->attempt($booking)->state ?? null,['prepared','form_ready'],true)
                && DB::table('rt_bookings')->where('id',$booking)->value('status')==='draft') {
                $flow->abandonBeforeFinish($booking);
            }
            throw $e;
        } catch (\RuntimeException $e) {
            if ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) throw $e;
            report($e);
            return response()->json(['booking_id'=>$booking,'confirmation_state'=>SupplierBookingAttempt::clientState($this->attempt($booking)->state ?? null),'message'=>'Confirmation not completed. Check status; manual review may be required.'],409);
        } finally { $lock->release(); }
    }
}
