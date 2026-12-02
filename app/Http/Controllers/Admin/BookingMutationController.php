<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use App\Services\Hotels\RateHawkBookingService;

class BookingMutationController extends Controller
{
    public static function eligible($booking): bool
    {
        if ($booking->status !== 'draft' || $booking->channel !== 'b2c' || $booking->company_id !== null || $booking->service_type !== 'hotel' || $booking->confirmed_at !== null) return false;
        // A prepared RateHawk attempt is local only; createForm locks the booking
        // and commits form_unknown before contacting the supplier.
        $attempts = DB::table('rt_supplier_booking_attempts')->where('booking_id', $booking->id)->get();
        foreach ($attempts as $attempt) {
            if ($attempt->operation !== 'ratehawk_hotel_booking' || $attempt->state !== 'prepared'
                || (string) $attempt->supplier_id !== (string) $booking->supplier_id) return false;
            if (DB::table('rt_ratehawk_booking_forms')->where('attempt_id', $attempt->id)->exists()) return false;
            if (DB::table('rt_supplier_external_refs')->where('attempt_id', $attempt->id)
                ->where(function ($q) { $q->where('reference_kind', '!=', 'partner_order_id')->orWhereNull('reference_kind'); })->exists()) return false;
        }
        foreach (['rt_financial_reservations','rt_financial_movements','rt_payment_allocations','rt_invoice_lines','rt_refunds','rt_cancellation_requests'] as $table) {
            if (DB::table($table)->where('booking_id',$booking->id)->exists()) return false;
        }
        return !DB::table('rt_payment_intents')->where('order_id',$booking->order_id)->exists();
    }
    private function booking(string $id, bool $lock = false)
    {
        $query = DB::table('rt_bookings')->where('id',$id);
        $booking = ($lock ? $query->lockForUpdate() : $query)->first();
        abort_unless($booking,404);
        abort_unless(self::eligible($booking),409,'Only direct hotel drafts without supplier submission or financial activity can be changed.');
        return $booking;
    }
    public function edit(string $id)
    {
        $booking = $this->booking($id);
        $guests = DB::table('rt_booking_guests')->where('booking_id',$id)->orderBy('id')->get();
        $contact = DB::table('rt_booking_supplier_contacts')->where('booking_id',$id)->first();
        abort_unless($contact && $guests->isNotEmpty(),409,'Booking contact or guests unavailable.');
        return view('admin.bookings.edit',compact('booking','guests') + ['email'=>Crypt::decryptString($contact->email_encrypted),'phone'=>Crypt::decryptString($contact->phone_encrypted)]);
    }
    public function update(Request $request,string $id)
    {
        $v=$request->validate(['version'=>'required|integer|min:1','email'=>'required|email|max:254','phone'=>'required|string|max:40|regex:/^\\+?[0-9 ()-]{7,40}$/D','guests'=>'required|array|min:1','guests.*.first_name'=>'required|string|max:150','guests.*.last_name'=>'required|string|max:150']);
        DB::transaction(function() use($request,$id,$v){
            $b=$this->booking($id,true);
            abort_unless((int)$b->version === (int)$v['version'],409,'Booking changed; reload.');
            $ids=DB::table('rt_booking_guests')->where('booking_id',$id)->pluck('id')->all();
            abort_unless(count($ids)===count($v['guests']) && !array_diff($ids,array_keys($v['guests'])),422,'Guest list mismatch.');
            foreach($v['guests'] as $guestId=>$guest){
                foreach(['first_name','last_name'] as $field) abort_unless(RateHawkBookingService::validGuestName(trim($guest[$field])),422,'Invalid supplier guest name.');
                DB::table('rt_booking_guests')->where('booking_id',$id)->where('id',$guestId)->update(['first_name'=>trim($guest['first_name']),'last_name'=>trim($guest['last_name'])]);
            }
            abort_unless(DB::table('rt_booking_supplier_contacts')->where('booking_id',$id)->update(['email_encrypted'=>Crypt::encryptString($v['email']),'phone_encrypted'=>Crypt::encryptString($v['phone']),'updated_at'=>now()])===1,409,'Contact unavailable.');
            DB::table('rt_bookings')->where('id',$id)->update(['version'=>$b->version+1,'updated_at'=>now()]);
            $this->audit($request,$id,'booking.updated');
        });
        return redirect()->route('admin.bookings.show',$id)->with('notice','Booking updated successfully.');
    }
    public function destroy(Request $request,string $id)
    {
        $v=$request->validate(['version'=>'required|integer|min:1']);
        DB::transaction(function() use($request,$id,$v){
            $b=$this->booking($id,true);
            abort_unless((int)$b->version === (int)$v['version'],409,'Booking changed; reload.');
            DB::table('rt_bookings')->where('id',$id)->update(['status'=>'archived','version'=>$b->version+1,'updated_at'=>now()]);
            $this->audit($request,$id,'booking.archived');
        });
        return redirect()->route('admin.bookings.index')->with('notice','Draft booking archived successfully.');
    }
    private function audit(Request $request,string $id,string $action): void
    {
        DB::table('rt_audit_events')->insert(['actor_user_id'=>$request->user()->id,'action'=>$action,'entity_type'=>'booking','entity_id'=>$id,'occurred_at'=>now(),'metadata'=>json_encode(['source'=>'admin'])]);
    }
}
