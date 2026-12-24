<?php
namespace App\Http\Controllers\Api\V1\B2B\Transportation;

use App\Http\Controllers\Controller;
use App\Modules\Transportation\Commercial\{CommercialPolicy, CommercialWorkflow};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class CommercialController extends Controller
{
    public function __construct(private readonly CommercialWorkflow $workflow,private readonly CommercialPolicy $policy) {}
    private function company(Request $r): string { return $r->attributes->get('authenticated_company_id'); }
    private function user(Request $r): int { return (int)$r->user()->getAuthIdentifier(); }
    private function out($data,int $status=200) { return response()->json(['data'=>$data],$status)->header('Cache-Control','private, no-store'); }

    public function options()
    {
        $s=$this->policy->settings();
        return $this->out([
            'services'=>['book_your_car','chauffeur'],'trip_types'=>['one_way','round_trip','multi_city'],
            'currencies'=>['USD','SAR','EGP'],
            'rental_packages'=>DB::table('rt_transport_rental_packages')->where('is_active',true)->orderBy('sort_order')->orderBy('name_en')->get([
                'id','code','name_en','name_ar','description_en','description_ar','duration_type','duration_minutes','min_duration_minutes','max_duration_minutes',
            ]),
            'vehicle_categories'=>DB::table('rt_transport_vehicle_categories')->where('is_active',true)->orderBy('sort_order')->get(['id','code','name_en','name_ar']),
            'coverage_cities'=>DB::table('rt_transport_coverage_areas as a')->join('rt_transport_providers as p','p.id','=','a.provider_id')
                ->where('a.is_active',true)->where('p.status','active')->select('a.country_code','a.city')->distinct()->orderBy('a.country_code')->orderBy('a.city')->get(),
            'booking_policy'=>[
                'book_your_car'=>['minimum_lead_minutes'=>(int)$s->rental_lead_minutes,'earliest_pickup_at'=>$this->policy->earliest('book_your_car',$s)->toIso8601String()],
                'chauffeur'=>['minimum_lead_minutes'=>(int)$s->chauffeur_lead_minutes,'earliest_pickup_at'=>$this->policy->earliest('chauffeur',$s)->toIso8601String()],
            ],
            'max_selected_vehicles'=>(int)config('transportation_commercial.max_vehicles',10),'max_stops'=>(int)config('transportation_commercial.max_stops',10),
        ]);
    }
    public function packages() { return $this->out(DB::table('rt_transport_rental_packages')->where('is_active',true)->orderBy('sort_order')->orderBy('name_en')->get(['id','code','name_en','name_ar','description_en','description_ar','duration_type','duration_minutes','min_duration_minutes','max_duration_minutes'])); }
    public function categories() { return $this->out(DB::table('rt_transport_vehicle_categories')->where('is_active',true)->orderBy('sort_order')->get(['id','code','name_en','name_ar'])); }
    public function routeEstimate(Request $r)
    {
        [$journey,$route]=$this->workflow->prepare($r->all());
        return $this->out(['service_type'=>$journey['service_type'],'route_estimate'=>$route,'price_is_final'=>false]);
    }
    public function search(Request $r)
    {
        $d=$r->validate(['page'=>['sometimes','integer','min:1','max:13']]);
        return $this->out($this->workflow->search($r->except('page'),(int)($d['page']??1)));
    }
    public function store(Request $r)
    {
        $d=$r->validate([
            'request_key'=>['required','string','max:100'],'request_mode'=>['sometimes',Rule::in(['compare'])],
            'vehicle_ids'=>['required_without:custom_request','array','list','max:'.config('transportation_commercial.max_vehicles',10)],
            'vehicle_ids.*'=>['required','uuid','distinct:ignore_case'],
            'custom_request'=>['sometimes','boolean'],
            'contact_name'=>['required','string','max:150'],'contact_phone'=>['required','string','max:40'],
            'contact_email'=>['required','email:rfc','max:254'],'notes'=>['nullable','string','max:2000'],
        ]);
        if (empty($d['vehicle_ids']) && empty($d['custom_request'])) throw \Illuminate\Validation\ValidationException::withMessages(['vehicle_ids'=>['Select at least one vehicle or request a custom quotation.']]);
        if (!empty($d['vehicle_ids']) && !empty($d['custom_request'])) throw \Illuminate\Validation\ValidationException::withMessages(['custom_request'=>['Custom request cannot also contain selected vehicles.']]);
        $row=$this->workflow->submit($this->company($r),$this->user($r),$r->except(array_keys($d)),$d);
        return $this->out($this->workflow->publicRequest($row),201);
    }
    public function index(Request $r)
    {
        $d=$r->validate(['service_type'=>['sometimes',Rule::in(['book_your_car','chauffeur'])]]);
        $rows=$this->workflow->scope($this->company($r),$this->user($r))->when(isset($d['service_type']),fn($q)=>$q->where('service_type',$d['service_type']))->orderByDesc('created_at')->paginate(20);
        return $this->out($rows->through(fn($row)=>$this->workflow->publicRequest($row,false)));
    }
    public function show(Request $r,string $request) { return $this->out($this->workflow->publicRequest($this->workflow->scope($this->company($r),$this->user($r))->where('id',$request)->firstOrFail())); }
    public function quotations(Request $r,string $request)
    {
        $row=$this->workflow->scope($this->company($r),$this->user($r))->where('id',$request)->firstOrFail();
        return $this->out(DB::table('rt_transport_quotations')->where('request_id',$row->id)->latest()->get()->map(fn($q)=>$this->workflow->publicQuote($q)));
    }
    public function accept(Request $r,string $quote)
    {
        $d=$r->validate(['accepted_total_minor'=>['required','integer','min:1','max:3000000000'],'currency'=>['required',Rule::in(['USD','SAR','EGP'])]]);
        return $this->out($this->workflow->publicRequest($this->workflow->accept($this->company($r),$this->user($r),$quote,(int)$d['accepted_total_minor'],$d['currency'])));
    }
    public function reject(Request $r,string $quote)
    {
        $this->workflow->reject($this->company($r),$this->user($r),$quote);
        return $this->out(['status'=>'rejected']);
    }
}
