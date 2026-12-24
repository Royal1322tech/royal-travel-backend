<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Transportation\Commercial\{CommercialPolicy, CommercialWorkflow, FleetAvailability};
use App\Modules\Identity\Services\PermissionService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class TransportationCommercialController extends Controller
{
    public function __construct(private readonly CommercialPolicy $policy,private readonly CommercialWorkflow $workflow,private readonly FleetAvailability $fleet) {}
    private function service(Request $r): string { return $r->route('service'); }
    private function prefix(string $service): string { return 'admin.transportation.commercial.'.($service==='chauffeur'?'chauffeur':'rental'); }
    private static function minor(?string $amount): ?int
    {
        if ($amount===null || $amount==='') return null;
        [$whole,$fraction]=array_pad(explode('.',$amount,2),2,'');
        return (int)$whole*100+(int)str_pad($fraction,2,'0');
    }
    private function actor(Request $r): int { return (int)$r->user()->getAuthIdentifier(); }
    private function requestRow(Request $r,string $id): object { return DB::table('rt_transport_requests')->where('id',$id)->where('service_type',$this->service($r))->firstOrFail(); }

    public function index(Request $r)
    {
        $service=$this->service($r); $prefix=$this->prefix($service);
        $filters=$r->validate([
            'tab'=>['sometimes',Rule::in(['enquiries','bookings'])],
            'status'=>['nullable',Rule::in(['pending_review','quotation_sent','rejected','awaiting_payment','hold_expired','upcoming','in_progress','completed','cancelled'])],
            'kind'=>['nullable','string','max:64'],'category'=>['nullable','string','max:64'],'vehicle'=>['nullable','uuid'],
            'q'=>['nullable','string','max:150'],'date_from'=>['nullable','date_format:Y-m-d'],'date_to'=>['nullable','date_format:Y-m-d',...($r->filled('date_from')?['after_or_equal:date_from']:[])],
        ]);
        $tab=$filters['tab']??'enquiries'; $status=$filters['status']??'';
        $base=DB::table('rt_transport_requests as r')->leftJoin('rt_bookings as b','b.id','=','r.booking_id')->where('r.service_type',$service);
        $bookingScope=fn($q)=>$q->whereNotNull('r.accepted_quote_id');
        if ($tab==='bookings') $bookingScope($base);
        $states=$tab==='bookings'?['awaiting_payment','hold_expired','upcoming','in_progress','completed','cancelled']:['pending_review','quotation_sent','rejected','awaiting_payment'];
        $applyStatus=function($q,string $state) {
            return match($state) {
                'awaiting_payment'=>$q->where('r.status','awaiting_payment')->whereNull('r.booking_id')->where('r.hold_expires_at','>',now()),
                'hold_expired'=>$q->where('r.status','awaiting_payment')->whereNull('r.booking_id')->where('r.hold_expires_at','<=',now()),
                'upcoming'=>$q->where('b.status','confirmed'),
                'in_progress'=>$q->where('b.status','in_progress'),
                'completed'=>$q->where('b.status','completed'),
                'cancelled'=>$q->whereIn('b.status',['cancelled','canceled']),
                'pending_review'=>$q->whereIn('r.status',['pending_review','under_review']),
                default=>$q->where('r.status',$state),
            };
        };
        $counts=['all'=>(clone $base)->count()];
        foreach ($states as $state) $counts[$state]=$applyStatus(clone $base,$state)->count();
        $q=clone $base;
        if ($status!=='') $applyStatus($q,$status);
        if (!empty($filters['kind'])) {
            if ($service==='chauffeur') {
                abort_unless(in_array($filters['kind'],['one_way','round_trip','multi_city'],true),422);
                $q->where('r.trip_type',$filters['kind']);
            } else {
                abort_unless(\Illuminate\Support\Str::isUuid($filters['kind']),422);
                $q->where('r.rental_package_id',$filters['kind']);
            }
        }
        if (!empty($filters['category'])) $q->where(fn($q)=>$q->where('r.category_code',$filters['category'])->orWhereExists(fn($x)=>$x->selectRaw('1')->from('rt_transport_request_items as i')->join('rt_vehicles as v','v.id','=','i.vehicle_id')->whereColumn('i.request_id','r.id')->where('v.vehicle_class',$filters['category'])));
        if (!empty($filters['vehicle'])) $q->whereExists(fn($x)=>$x->selectRaw('1')->from('rt_transport_request_items as i')->whereColumn('i.request_id','r.id')->where('i.vehicle_id',$filters['vehicle']));
        if (!empty($filters['q'])) {
            $search='%'.$filters['q'].'%';
            $q->where(fn($x)=>$x->where('r.request_no','ilike',$search)->orWhere('b.booking_no','ilike',$search)->orWhere('r.contact_name','ilike',$search)->orWhere('r.contact_phone','ilike',$search)->orWhereRaw("r.journey::text ILIKE ?",[$search]));
        }
        if (!empty($filters['date_from'])) $q->where('r.pickup_at','>=',CarbonImmutable::parse($filters['date_from'],'UTC')->startOfDay());
        if (!empty($filters['date_to'])) $q->where('r.pickup_at','<',CarbonImmutable::parse($filters['date_to'],'UTC')->addDay()->startOfDay());
        $rows=$q->select('r.*','b.booking_no','b.status as booking_status')->selectSub(DB::table('rt_transport_request_items')->whereColumn('request_id','r.id')->selectRaw('count(*)'),'option_count')
            ->orderByDesc('r.created_at')->paginate(15)->withQueryString();
        $quotes=DB::table('rt_transport_quotations as q')->leftJoin('rt_drivers as d','d.id','=','q.driver_id')->whereIn('q.id',$rows->pluck('accepted_quote_id')->filter())->get(['q.*','d.full_name as driver_name'])->keyBy('id');
        $categories=DB::table('rt_transport_vehicle_categories')->orderBy('sort_order')->get();
        $packages=DB::table('rt_transport_rental_packages')->orderBy('sort_order')->get();
        $vehicles=DB::table('rt_vehicles')->where('approval_status','approved')->orderBy('brand')->orderBy('model')->get(['id','brand','model']);
        return view('admin.transportation.commercial.index',compact('service','prefix','tab','status','states','counts','rows','quotes','filters','categories','packages','vehicles'));
    }
    public function show(Request $r,string $id)
    {
        $row=$this->requestRow($r,$id); $service=$row->service_type; $prefix=$this->prefix($service);
        $journey=$this->workflow->journey($row); $route=CommercialWorkflow::decode($row->route_estimate);
        $items=DB::table('rt_transport_request_items')->where('request_id',$row->id)->orderBy('created_at')->get();
        $quotes=DB::table('rt_transport_quotations')->where('request_id',$row->id)->orderByDesc('created_at')->get()->groupBy('request_item_id');
        $vehicles=$this->fleet->candidates($journey)->orderBy('v.brand')->orderBy('v.model')->get();
        $drivers=DB::table('rt_drivers')->where('approval_status','approved')->where('operation_status','available')->orderBy('full_name')->get(['id','provider_id','full_name']);
        $events=DB::table('rt_transport_request_events as e')->join('users as u','u.id','=','e.actor_id')->where('e.request_id',$row->id)->orderByDesc('e.id')->get(['e.*','u.name']);
        $canManage=app(PermissionService::class)->adminCan($r->user(),'transportation.commercial.manage');
        return view('admin.transportation.commercial.show',compact('row','service','prefix','journey','route','items','quotes','vehicles','drivers','events','canManage'));
    }
    public function quote(Request $r,string $id,string $item)
    {
        $this->requestRow($r,$id);
        $d=$r->validate(['vehicle_id'=>['required','uuid'],'driver_id'=>['required','uuid'],
            'supplier_cost'=>['required','regex:/^\d{1,7}(?:\.\d{1,2})?$/'],
            'royal_commission'=>['required','regex:/^\d{1,7}(?:\.\d{1,2})?$/'],'extra'=>['nullable','regex:/^\d{1,7}(?:\.\d{1,2})?$/'],
            'valid_hours'=>['required','integer','min:1','max:168'],'terms'=>['nullable','string','max:2000'],
            'ends_at'=>['nullable','array','list','max:10'],'ends_at.*'=>['required','date_format:Y-m-d\TH:i'],
        ]);
        $d['ends_at']=array_map(fn($value)=>$value.':00+00:00',$d['ends_at']??[]);
        $d['supplier_cost_minor']=self::minor($d['supplier_cost']);
        $d['royal_commission_minor']=self::minor($d['royal_commission']);
        $d['extra_minor']=self::minor($d['extra']??null)??0;
        $this->workflow->sendQuote($id,$item,$this->actor($r),$d);
        return back()->with('success','Quotation sent to customer account.');
    }
    public function unavailable(Request $r,string $id,string $item)
    {
        $this->requestRow($r,$id); $this->workflow->unavailable($id,$item,$this->actor($r));
        return back()->with('success','Option marked unavailable.');
    }

    public function packages()
    {
        return view('admin.transportation.commercial.packages',['packages'=>DB::table('rt_transport_rental_packages')->orderBy('sort_order')->orderBy('name_en')->paginate(20)]);
    }
    public function savePackage(Request $r,?string $id=null)
    {
        if ($id) DB::table('rt_transport_rental_packages')->where('id',$id)->firstOrFail();
        $d=$r->validate(['code'=>['required','alpha_dash','max:64',Rule::unique('rt_transport_rental_packages','code')->ignore($id)],
            'name_en'=>['required','string','max:120'],'name_ar'=>['required','string','max:120'],'description_en'=>['nullable','string','max:1000'],'description_ar'=>['nullable','string','max:1000'],
            'duration_type'=>['required',Rule::in(['fixed','flexible','custom'])],
            'duration_minutes'=>['required_if:duration_type,fixed','nullable','integer','min:1','max:43200'],
            'min_duration_minutes'=>['required_unless:duration_type,fixed','nullable','integer','min:1','max:43200'],
            'max_duration_minutes'=>['required_unless:duration_type,fixed','nullable','integer','min:1','max:43200','gte:min_duration_minutes'],
            'sort_order'=>['required','integer','min:0','max:10000'],'is_active'=>['required','boolean'],
        ]);
        if ($d['duration_type']==='fixed') { $d['min_duration_minutes']=null; $d['max_duration_minutes']=null; }
        else $d['duration_minutes']=null;
        DB::transaction(function() use($d,$id) {
            $this->policy->settings(true);
            if ($id) DB::table('rt_transport_rental_packages')->where('id',$id)->update($d+['updated_at'=>now()]);
            else DB::table('rt_transport_rental_packages')->insert($d+['id'=>CommercialWorkflow::uuid(),'created_at'=>now(),'updated_at'=>now()]);
        });
        return back()->with('success','Rental package saved.');
    }
    public function settings()
    {
        return view('admin.transportation.commercial.settings',['settings'=>$this->policy->settings(),
            'rates'=>DB::table('rt_transport_distance_rates as r')->leftJoin('rt_vehicles as v','v.id','=','r.vehicle_id')->leftJoin('rt_transport_providers as p','p.id','=','r.provider_id')
                ->select('r.*','v.brand','v.model','p.company_name')->orderByDesc('r.updated_at')->paginate(20),
            'providers'=>DB::table('rt_transport_providers')->where('status','active')->orderBy('company_name')->get(['id','company_name','partner_type']),
            'vehicles'=>DB::table('rt_vehicles as v')->join('rt_transport_providers as p','p.id','=','v.provider_id')->where('v.approval_status','approved')->orderBy('v.brand')->get(['v.id','v.brand','v.model','p.company_name']),
        ]);
    }
    public function saveSettings(Request $r)
    {
        $d=$r->validate(['rental_lead_hours'=>['required','integer','min:0','max:720'],'chauffeur_lead_hours'=>['required','integer','min:0','max:720'],
            'buffer_minutes'=>['required','integer','min:0','max:240'],'hold_minutes'=>['required','integer','min:5','max:120']]);
        DB::transaction(function() use($d) {
            $this->policy->settings(true);
            DB::table('rt_transport_commercial_settings')->where('id',1)->update(['rental_lead_minutes'=>$d['rental_lead_hours']*60,
                'chauffeur_lead_minutes'=>$d['chauffeur_lead_hours']*60,'buffer_minutes'=>$d['buffer_minutes'],'hold_minutes'=>$d['hold_minutes'],'updated_at'=>now()]);
        });
        return back()->with('success','Booking lead-time policy saved.');
    }
    public function rate(Request $r)
    {
        $d=$r->validate(['scope_type'=>['required',Rule::in(['provider','vehicle'])],'scope_id'=>['required','uuid'],'currency'=>['required',Rule::in(['USD','SAR','EGP'])],
            'pricing_mode'=>['required',Rule::in(['per_km','manual'])],
            'rate'=>['required_if:pricing_mode,per_km','nullable','regex:/^\d{1,4}(?:\.\d{1,2})?$/','numeric','min:0.01'],
            'minimum'=>['nullable','regex:/^\d{1,7}(?:\.\d{1,2})?$/'],'max_distance_km'=>['nullable','integer','min:1','max:20000'],'is_active'=>['required','boolean']]);
        $d['rate_minor']=self::minor($d['rate']??null);
        $d['minimum_minor']=self::minor($d['minimum']??null);
        $type=$d['scope_type']; $id=$d['scope_id'];
        DB::table($type==='vehicle'?'rt_vehicles':'rt_transport_providers')->where('id',$id)->firstOrFail();
        DB::transaction(function() use($d,$type,$id) {
            $this->policy->settings(true);
            $key=['scope_type'=>$type,'scope_id'=>$id,'currency'=>$d['currency']];
            $existing=DB::table('rt_transport_distance_rates')->where($key)->first();
            $values=['provider_id'=>$type==='provider'?$id:null,'vehicle_id'=>$type==='vehicle'?$id:null,'pricing_mode'=>$d['pricing_mode'],
                'rate_minor'=>$d['pricing_mode']==='manual'?null:($d['rate_minor']??null),'minimum_minor'=>$d['pricing_mode']==='manual'?null:($d['minimum_minor']??null),
                'max_distance_km'=>$d['pricing_mode']==='manual'?null:($d['max_distance_km']??null),'is_active'=>$d['is_active'],'updated_at'=>now()];
            if ($existing) DB::table('rt_transport_distance_rates')->where('id',$existing->id)->update($values);
            else DB::table('rt_transport_distance_rates')->insert($key+$values+['id'=>CommercialWorkflow::uuid(),'created_at'=>now()]);
        });
        return back()->with('success','Distance pricing policy saved.');
    }
    public function availability()
    {
        $blocks=DB::table('rt_transport_commercial_blocks as b')->leftJoin('rt_vehicles as v','v.id','=','b.vehicle_id')->leftJoin('rt_drivers as d','d.id','=','b.driver_id')
            ->select('b.*','v.brand','v.model','d.full_name')->orderByDesc('b.starts_at')->paginate(20);
        $vehicles=DB::table('rt_vehicles')->where('approval_status','approved')->orderBy('brand')->get(['id','brand','model']);
        $drivers=DB::table('rt_drivers')->where('approval_status','approved')->orderBy('full_name')->get(['id','full_name']);
        return view('admin.transportation.commercial.availability',compact('blocks','vehicles','drivers'));
    }
    public function block(Request $r)
    {
        $d=$r->validate(['vehicle_id'=>['nullable','required_without:driver_id','uuid','exists:rt_vehicles,id'],
            'driver_id'=>['nullable','required_without:vehicle_id','uuid','exists:rt_drivers,id'],
            'starts_at'=>['required','date_format:Y-m-d\TH:i'],'ends_at'=>['required','date_format:Y-m-d\TH:i','after:starts_at'],
            'reason'=>['required','string','max:500']]);
        $d['starts_at'].=':00+00:00'; $d['ends_at'].=':00+00:00';
        DB::transaction(function() use($d) {
            $s=$this->policy->settings(true);
            if (!empty($d['vehicle_id'])) DB::table('rt_vehicles')->where('id',$d['vehicle_id'])->lockForUpdate()->firstOrFail();
            if (!empty($d['driver_id'])) DB::table('rt_drivers')->where('id',$d['driver_id'])->lockForUpdate()->firstOrFail();
            // Reject blocks that collide with existing reservations rather than silently displacing a customer.
            abort_unless($this->fleet->free($d['vehicle_id']??'00000000-0000-0000-0000-000000000000',$d['driver_id']??null,[['start'=>$d['starts_at'],'end'=>$d['ends_at']]],(int)$s->buffer_minutes),409,'Resource is already reserved or blocked.');
            DB::table('rt_transport_commercial_blocks')->insert($d+['id'=>CommercialWorkflow::uuid(),'kind'=>'manual','created_at'=>now(),'updated_at'=>now()]);
        });
        return back()->with('success','Availability block added.');
    }
    public function release(Request $r,string $block)
    {
        DB::transaction(function() use($block) {
            $this->policy->settings(true);
            DB::table('rt_transport_commercial_blocks')->where('id',$block)->where('kind','manual')->whereNull('released_at')->update(['released_at'=>now(),'updated_at'=>now()]);
        });
        return back()->with('success','Manual block released.');
    }
}
