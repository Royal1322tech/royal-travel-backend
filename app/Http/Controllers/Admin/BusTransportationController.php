<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Transportation\Bus\{BusInventory,BusWorkflow,BusCheckout};
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class BusTransportationController extends Controller
{
    public function __construct(private BusInventory $inventory,private BusWorkflow $workflow,private BusCheckout $checkout) {}
    private function actor(Request $r): int { return (int)$r->user()->id; }
    private function minor(?string $value): ?int { return $value===null||$value===''?null:(int)bcmul($value,'100',0); }
    private function buses()
    {
        return DB::table('rt_vehicles as v')->join('rt_transport_providers as p','p.id','=','v.provider_id')->leftJoin('rt_bus_profiles as b','b.vehicle_id','=','v.id')->whereIn('v.vehicle_class',BusInventory::CLASSES)->orderBy('v.brand')->get(['v.id','v.brand','v.model','v.seats','v.luggage_capacity','v.status','v.approval_status','v.operation_status','p.company_name','b.charter_enabled','b.seat_enabled','b.amenities']);
    }
    private function drivers()
    {
        return DB::table('rt_drivers')->where('status','active')->where('approval_status','approved')->where('operation_status','available')->orderBy('full_name')->get(['id','full_name','provider_id']);
    }
    public function index(Request $r,string $mode)
    {
        abort_unless(in_array($mode,['charter','seat'],true),404);
        $d=$r->validate(['status'=>['nullable',Rule::in(['pending_review','quotation_sent','awaiting_payment','hold_expired','confirmed','completed','cancel_requested','cancelled','rejected'])],'q'=>['nullable','string','max:100'],'date_from'=>['nullable','date_format:Y-m-d'],'date_to'=>['nullable','date_format:Y-m-d','after_or_equal:date_from'],'charter_type'=>['nullable',Rule::in(['duration','one_way','round_trip','multi_city'])]]);
        $base=DB::table('rt_bus_requests')->where('mode',$mode);
        $counts=[];
        foreach(['pending_review','quotation_sent','awaiting_payment','hold_expired','confirmed','completed','cancel_requested','cancelled','rejected'] as $status) {
            $query=clone $base;
            if($status==='hold_expired') $query->where('status','awaiting_payment')->where('hold_expires_at','<=',now());
            elseif($status==='awaiting_payment') $query->where('status',$status)->where('hold_expires_at','>',now());
            else $query->where('status',$status);
            $counts[$status]=$query->count();
        }
        $rows=(clone $base)->when($d['status']??null,function($q,$status) {
            if($status==='hold_expired') $q->where('status','awaiting_payment')->where('hold_expires_at','<=',now());
            elseif($status==='awaiting_payment') $q->where('status',$status)->where('hold_expires_at','>',now());
            else $q->where('status',$status);
        })->when($d['q']??null,fn($q,$term)=>$q->where(fn($q)=>$q->where('request_no','ilike','%'.$term.'%')->orWhere('contact_name','ilike','%'.$term.'%')->orWhere('contact_phone','ilike','%'.$term.'%')))->when($d['date_from']??null,fn($q,$v)=>$q->whereDate('pickup_at','>=',$v))->when($d['date_to']??null,fn($q,$v)=>$q->whereDate('pickup_at','<=',$v))->when($mode==='charter' && !empty($d['charter_type']),fn($q)=>$q->whereRaw("journey->>'charter_type' = ?",[$d['charter_type']]))->latest()->paginate(20)->withQueryString();
        return view('admin.transportation.bus.index',compact('mode','counts','rows','d'));
    }
    public function show(string $id)
    {
        $row=DB::table('rt_bus_requests')->where('id',$id)->firstOrFail();
        return view('admin.transportation.bus.show',['row'=>$row,'data'=>$this->workflow->publicRequest($row),'buses'=>$this->buses(),'drivers'=>$this->drivers(),'departures'=>DB::table('rt_bus_departures')->where('status','scheduled')->where('ends_at','>',now())->orderBy('starts_at')->limit(250)->get(),'events'=>DB::table('rt_bus_events')->where('request_id',$id)->latest('id')->get()]);
    }
    public function quote(Request $r,string $id)
    {
        $d=$r->validate(['total'=>['nullable','regex:/^\d{1,8}(?:\.\d{1,2})?$/'],'valid_hours'=>['required','integer','min:1','max:168'],'terms'=>['nullable','string','max:4000'],
            'vehicles'=>['sometimes','array','list','max:10'],'vehicles.*.vehicle_id'=>['required','uuid'],'vehicles.*.driver_id'=>['required','uuid'],'departure_id'=>['nullable','uuid'],'from_seq'=>['nullable','integer','min:1'],'to_seq'=>['nullable','integer','min:2']]);
        $d['total_minor']=$this->minor($d['total']??null);
        $this->workflow->sendQuote($id,$this->actor($r),$d);
        return back()->with('success','Quotation sent.');
    }
    public function decline(Request $r,string $id)
    {
        $d=$r->validate(['reason'=>['required','string','max:1000']]);
        DB::transaction(function() use($id,$r,$d) {
            $this->inventory->lock(); $row=DB::table('rt_bus_requests')->where('id',$id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($this->workflow->status($row),['pending_review','quotation_sent','hold_expired'],true),409,'REQUEST_CLOSED');
            $this->workflow->release($row);
            DB::table('rt_bus_quotes')->where('request_id',$id)->where('status','sent')->update(['status'=>'withdrawn','updated_at'=>now()]);
            DB::table('rt_bus_requests')->where('id',$id)->update(['status'=>'rejected','updated_at'=>now()]);
            $this->workflow->event($id,$this->actor($r),'request_declined',['reason'=>$d['reason']]);
        },3);
        return back()->with('success','Request declined.');
    }
    public function cancellation(Request $r,string $id)
    {
        $d=$r->validate(['decision'=>['required',Rule::in(['approve','reject'])]]);
        $this->checkout->reviewCancellation($id,$this->actor($r),$d['decision']==='approve');
        return back()->with('success','Cancellation decision saved.');
    }
    public function complete(Request $r,string $id)
    {
        DB::transaction(function() use($r,$id) {
            $this->inventory->lock();
            $row=DB::table('rt_bus_requests')->where('id',$id)->lockForUpdate()->firstOrFail();
            if($row->status==='completed') return;
            abort_unless($row->status==='confirmed' && $row->booking_id,409,'BOOKING_NOT_CONFIRMED');
            $q=DB::table('rt_bus_quotes')->where('id',$row->accepted_quote_id)->firstOrFail();
            $a=BusInventory::decode($q->allocation);
            abort_unless(CarbonImmutable::parse($a['end_at'])->lte(now()),409,'TRIP_NOT_FINISHED');
            $core=DB::table('rt_bookings')->where('id',$row->booking_id)->where('source','bus')->where('status','confirmed')->lockForUpdate()->firstOrFail();
            DB::table('rt_bookings')->where('id',$core->id)->update(['status'=>'completed','updated_at'=>now()]);
            DB::table('rt_orders')->where('id',$core->order_id)->update(['status'=>'completed','updated_at'=>now()]);
            DB::table('rt_transport_assignments')->where('booking_id',$row->booking_id)->update(['status'=>'completed']);
            DB::table('rt_bus_requests')->where('id',$id)->update(['status'=>'completed','updated_at'=>now()]);
            $this->workflow->event($id,$this->actor($r),'trip_completed');
        },3);
        return back()->with('success','Trip marked completed.');
    }
    public function fleet() { return view('admin.transportation.bus.fleet',['buses'=>$this->buses()]); }
    public function saveFleet(Request $r,string $vehicle)
    {
        $d=$r->validate(['charter_enabled'=>['required','boolean'],'seat_enabled'=>['required','boolean'],'amenities'=>['sometimes','array'],'amenities.*'=>[Rule::in(['wifi','air_conditioning','screens','charging','restroom','large_luggage','wheelchair_access'])]]);
        DB::transaction(function() use($vehicle,$d) {
            $this->inventory->lock(); DB::table('rt_vehicles')->where('id',$vehicle)->whereIn('vehicle_class',BusInventory::CLASSES)->lockForUpdate()->firstOrFail();
            if(!$d['seat_enabled']) abort_if(DB::table('rt_bus_departures')->where('vehicle_id',$vehicle)->where('status','scheduled')->where('ends_at','>',now())->exists(),409,'CANCEL_FUTURE_DEPARTURES_FIRST');
            $exists=DB::table('rt_bus_profiles')->where('vehicle_id',$vehicle)->exists();
            $data=['charter_enabled'=>(bool)$d['charter_enabled'],'seat_enabled'=>(bool)$d['seat_enabled'],'amenities'=>BusInventory::json(array_values(array_unique($d['amenities']??[]))),'updated_at'=>now()];
            if($exists) DB::table('rt_bus_profiles')->where('vehicle_id',$vehicle)->update($data);
            else DB::table('rt_bus_profiles')->insert($data+['vehicle_id'=>$vehicle,'created_at'=>now()]);
        },3);
        return back()->with('success','Bus booking modes saved.');
    }
    public function settings()
    {
        return view('admin.transportation.bus.settings',['settings'=>$this->inventory->settings(),'packages'=>DB::table('rt_bus_packages')->orderBy('name_en')->get(),
            'rates'=>DB::table('rt_bus_rates')->latest()->get(),'buses'=>$this->buses(),'providers'=>DB::table('rt_transport_providers')->where('status','active')->orderBy('company_name')->get(['id','company_name'])]);
    }
    public function saveSettings(Request $r)
    {
        $d=$r->validate(['charter_lead_minutes'=>['required','integer','min:0','max:43200'],'seat_lead_minutes'=>['required','integer','min:0','max:43200'],
            'hold_minutes'=>['required','integer','min:5','max:120'],'bank_hold_minutes'=>['required','integer','min:5','max:1440'],'free_cancel_minutes'=>['required','integer','min:0','max:43200'],'late_refund_percent'=>['required','integer','min:0','max:100']]);
        DB::transaction(function() use($d) { $this->inventory->lock(); DB::table('rt_bus_settings')->where('id',1)->update($d+['updated_at'=>now()]); },3);
        return back()->with('success','Bus policy saved.');
    }
    public function package(Request $r,?string $id=null)
    {
        $d=$r->validate(['name_en'=>['required','string','max:120'],'name_ar'=>['required','string','max:120'],'duration_type'=>['required',Rule::in(['fixed','flexible','custom'])],
            'duration_minutes'=>['required_if:duration_type,fixed','nullable','integer','min:1','max:43200'],'min_duration_minutes'=>['required_unless:duration_type,fixed','nullable','integer','min:1','max:43200'],
            'max_duration_minutes'=>['required_unless:duration_type,fixed','nullable','integer','min:1','max:43200'],'is_active'=>['required','boolean']]);
        if($d['duration_type']==='fixed') { $d['min_duration_minutes']=null; $d['max_duration_minutes']=null; }
        else { $d['duration_minutes']=null; if($d['max_duration_minutes']<$d['min_duration_minutes']) BusInventory::fail('max_duration_minutes','Maximum must be at least minimum.'); }
        DB::transaction(function() use($d,$id) {
            $this->inventory->lock();
            if($id) { DB::table('rt_bus_packages')->where('id',$id)->firstOrFail(); DB::table('rt_bus_packages')->where('id',$id)->update($d+['updated_at'=>now()]); }
            else DB::table('rt_bus_packages')->insert($d+['id'=>BusInventory::uuid(),'created_at'=>now(),'updated_at'=>now()]);
        },3);
        return back()->with('success','Bus duration package saved.');
    }
    public function rate(Request $r)
    {
        $d=$r->validate(['scope_type'=>['required',Rule::in(['vehicle','provider'])],'scope_id'=>['required','uuid'],'currency'=>['required',Rule::in(BusInventory::CURRENCIES)],
            'pricing_mode'=>['required',Rule::in(['manual','per_hour','per_day','per_km','per_package'])],'package_id'=>['required_if:pricing_mode,per_package','nullable','uuid'],'rate'=>['required_unless:pricing_mode,manual','nullable','regex:/^\d{1,7}(?:\.\d{1,2})?$/','numeric','min:0.01'],
            'minimum'=>['nullable','regex:/^\d{1,7}(?:\.\d{1,2})?$/'],'max_distance_km'=>['nullable','integer','min:1','max:20000'],'is_active'=>['required','boolean']]);
        DB::transaction(function() use($d) {
            $this->inventory->lock();
            if($d['scope_type']==='vehicle') DB::table('rt_vehicles')->where('id',$d['scope_id'])->whereIn('vehicle_class',BusInventory::CLASSES)->firstOrFail();
            else DB::table('rt_transport_providers')->where('id',$d['scope_id'])->firstOrFail();
            $key=array_intersect_key($d,array_flip(['scope_type','scope_id','currency','pricing_mode']));
            $key['package_id']=$d['pricing_mode']==='per_package'?DB::table('rt_bus_packages')->where('id',$d['package_id'])->firstOrFail()->id:null;
            $data=['rate_minor'=>$d['pricing_mode']==='manual'?null:$this->minor($d['rate']),'minimum_minor'=>$this->minor($d['minimum']??null),'max_distance_km'=>$d['max_distance_km']??null,'is_active'=>$d['is_active'],'updated_at'=>now()];
            if(DB::table('rt_bus_rates')->where($key)->exists()) DB::table('rt_bus_rates')->where($key)->update($data);
            else DB::table('rt_bus_rates')->insert($key+$data+['id'=>BusInventory::uuid(),'created_at'=>now()]);
        },3);
        return back()->with('success','Bus pricing saved.');
    }
    public function routes()
    {
        return view('admin.transportation.bus.routes',['routes'=>DB::table('rt_bus_routes')->latest()->paginate(20)]);
    }
    public function saveRoute(Request $r)
    {
        $d=$r->validate(['name'=>['required','string','max:160'],'country_code'=>['required','regex:/^[A-Za-z]{2}$/'],'stops'=>['required','array','list','min:2','max:'.config('transportation_bus.max_stops',20)],'stops.*'=>['array:city,address'],'stops.*.city'=>['required','string','max:120'],'stops.*.address'=>['required','string','max:500']]);
        DB::transaction(function() use($d) {
            $this->inventory->lock(); DB::table('rt_bus_routes')->insert(['id'=>BusInventory::uuid(),'name'=>$d['name'],'country_code'=>strtoupper($d['country_code']),'stops'=>BusInventory::json($d['stops']),'is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);
        },3);
        return back()->with('success','Route created.');
    }
    public function departures(Request $r)
    {
        $d=$r->validate(['route_id'=>['nullable','uuid']]);
        $routes=DB::table('rt_bus_routes')->where('is_active',true)->orderBy('name')->get();
        $selected=isset($d['route_id'])?$routes->firstWhere('id',$d['route_id']):null;
        return view('admin.transportation.bus.departures',['routes'=>$routes,'selected'=>$selected,'buses'=>$this->buses(),'drivers'=>$this->drivers(),'departures'=>DB::table('rt_bus_departures as d')->join('rt_bus_routes as r','r.id','=','d.route_id')->join('rt_vehicles as v','v.id','=','d.vehicle_id')->select('d.*','r.name as route_name','v.brand','v.model')->orderByDesc('d.starts_at')->paginate(20)]);
    }
    public function createDeparture(Request $r)
    {
        $d=$r->validate(['route_id'=>['required','uuid'],'vehicle_id'=>['required','uuid'],'driver_id'=>['required','uuid'],'capacity'=>['required','integer','min:1','max:100'],
            'schedule'=>['required','array','list','min:2','max:20'],'schedule.*'=>['array:arrival_at,departure_at'],
            'schedule.*.arrival_at'=>['nullable','date_format:Y-m-d\TH:i'],'schedule.*.departure_at'=>['nullable','date_format:Y-m-d\TH:i']]);
        DB::transaction(function() use($d) {
            $this->inventory->lock();
            $route=DB::table('rt_bus_routes')->where('id',$d['route_id'])->where('is_active',true)->firstOrFail();
            $stops=BusInventory::decode($route->stops); $last=count($stops)-1;
            if(count($d['schedule'])!==count($stops)) BusInventory::fail('schedule','Supply all stop times.');
            $prev=null;
            foreach($stops as $i=>&$stop) {
                $item=$d['schedule'][$i]; $arrival=!empty($item['arrival_at'])?$item['arrival_at'].':00+00:00':null; $depart=!empty($item['departure_at'])?$item['departure_at'].':00+00:00':null;
                if(($i>0 && !$arrival)||($i<$last && !$depart)||($i===0 && $arrival)||($i===$last && $depart)) BusInventory::fail('schedule','First stop departure; intermediate arrival and departure; final stop arrival.');
                if($prev && CarbonImmutable::parse($arrival)->lte(CarbonImmutable::parse($prev))) BusInventory::fail('schedule','Arrivals must follow previous departure.');
                if($arrival && $depart && CarbonImmutable::parse($depart)->lt(CarbonImmutable::parse($arrival))) BusInventory::fail('schedule','Departure must not precede arrival.');
                $stop['sequence']=$i+1; $stop['arrival_at']=$arrival; $stop['departure_at']=$depart; $prev=$depart;
            }
            unset($stop);
            $j=['country_code'=>$route->country_code,'city'=>$stops[0]['city'],'pickup_at'=>$stops[0]['departure_at'],'end_at'=>$stops[$last]['arrival_at']];
            abort_unless(CarbonImmutable::parse($j['pickup_at'])->gt(now()),422,'DEPARTURE_MUST_BE_FUTURE');
            $this->inventory->lockResources([$d['vehicle_id']],[$d['driver_id']]);
            $v=$this->inventory->eligible($j,'seat',$d['vehicle_id'],$d['driver_id']);
            abort_unless($d['capacity']<=(int)$v->seats,422,'CAPACITY_EXCEEDS_BUS');
            $block=$this->inventory->block($v->id,$d['driver_id'],$j,'bus_departure');
            DB::table('rt_bus_departures')->insert(['id'=>BusInventory::uuid(),'route_id'=>$route->id,'vehicle_id'=>$v->id,'driver_id'=>$d['driver_id'],'block_id'=>$block,'country_code'=>$route->country_code,'stops'=>BusInventory::json($stops),'capacity'=>$d['capacity'],'starts_at'=>$j['pickup_at'],'ends_at'=>$j['end_at'],'status'=>'scheduled','created_at'=>now(),'updated_at'=>now()]);
        },3);
        return back()->with('success','Departure scheduled. Fleet capacity reserved.');
    }
    public function departure(string $id)
    {
        $dep=DB::table('rt_bus_departures')->where('id',$id)->firstOrFail();
        $stops=BusInventory::decode($dep->stops); $segments=[];
        for($i=1;$i<count($stops);$i++) $segments[]=['from'=>$stops[$i-1]['city'],'to'=>$stops[$i]['city'],'available'=>$this->inventory->availableSeats($dep,$i,$i+1)];
        $manifest=DB::table('rt_bus_seat_reservations as s')->join('rt_bus_requests as r','r.id','=','s.request_id')->join('rt_bus_passengers as p','p.request_id','=','s.request_id')->where('s.departure_id',$id)->where('s.status','confirmed')->select('p.full_name','p.phone','s.from_seq','s.to_seq','r.request_no')->orderBy('s.from_seq')->get();
        return view('admin.transportation.bus.departure',['dep'=>$dep,'stops'=>$stops,'segments'=>$segments,'manifest'=>$manifest,'fares'=>DB::table('rt_bus_fares')->where('departure_id',$id)->orderBy('from_seq')->orderBy('to_seq')->get()]);
    }
    public function fare(Request $r,string $id)
    {
        $d=$r->validate(['from_seq'=>['required','integer','min:1','max:20'],'to_seq'=>['required','integer','gt:from_seq','max:20'],'currency'=>['required',Rule::in(BusInventory::CURRENCIES)],'amount'=>['nullable','regex:/^\d{1,7}(?:\.\d{1,2})?$/','numeric','min:0.01']]);
        DB::transaction(function() use($d,$id) {
            $this->inventory->lock(); $dep=DB::table('rt_bus_departures')->where('id',$id)->where('status','scheduled')->lockForUpdate()->firstOrFail();
            abort_unless($d['to_seq']<=count(BusInventory::decode($dep->stops)),422,'INVALID_STOP_PAIR');
            $key=['departure_id'=>$id,'from_seq'=>$d['from_seq'],'to_seq'=>$d['to_seq'],'currency'=>$d['currency']];
            $data=['amount_minor'=>$this->minor($d['amount']??null),'updated_at'=>now()];
            if(DB::table('rt_bus_fares')->where($key)->exists()) DB::table('rt_bus_fares')->where($key)->update($data);
            else DB::table('rt_bus_fares')->insert($key+$data+['id'=>BusInventory::uuid(),'created_at'=>now()]);
        },3);
        return back()->with('success','Seat fare saved.');
    }
    public function cancelDeparture(string $id)
    {
        DB::transaction(function() use($id) {
            $this->inventory->lock(); $dep=DB::table('rt_bus_departures')->where('id',$id)->lockForUpdate()->firstOrFail();
            if($dep->status==='cancelled') return;
            abort_unless($dep->status==='scheduled' && CarbonImmutable::parse($dep->starts_at)->gt(now()),409,'DEPARTURE_CANNOT_BE_CANCELLED');
            abort_if(DB::table('rt_bus_seat_reservations')->where('departure_id',$id)->where(fn($q)=>$q->where('status','confirmed')->orWhere(fn($q)=>$q->where('status','held')->where('expires_at','>',now())))->exists(),409,'CANCEL_OR_REBOOK_PASSENGERS_FIRST');
            DB::table('rt_bus_departures')->where('id',$id)->update(['status'=>'cancelled','updated_at'=>now()]);
            DB::table('rt_transport_commercial_blocks')->where('id',$dep->block_id)->update(['released_at'=>now(),'updated_at'=>now()]);
        },3);
        return back()->with('success','Departure cancelled.');
    }
}
