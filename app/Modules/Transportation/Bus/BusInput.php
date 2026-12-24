<?php
namespace App\Modules\Transportation\Bus;

use App\Modules\Transportation\Commercial\{JourneyInput,RouteEstimator};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{DB,Validator};
use Illuminate\Validation\Rule;

final class BusInput
{
    public function __construct(private BusInventory $inventory, private JourneyInput $journeys,private RouteEstimator $routes) {}
    public function charter(array $raw,bool $estimate=true): array
    {
        $d=Validator::make($raw,[
            'charter_type'=>['required',Rule::in(['duration','one_way','round_trip','multi_city'])],
            'country_code'=>['required','regex:/^[A-Za-z]{2}$/'],'city'=>['required','string','max:120'],
            'passengers'=>['required','integer','min:1','max:600'],'luggage'=>['nullable','integer','min:0','max:600'],
            'bus_count'=>['required','integer','min:1','max:'.config('transportation_bus.max_buses',10)],
            'currency'=>['required',Rule::in(BusInventory::CURRENCIES)],
            'pickup_at'=>['required_if:charter_type,duration','nullable','date_format:'.BusInventory::DATE],
            'end_at'=>['nullable','date_format:'.BusInventory::DATE],
            'pickup_location'=>['required_if:charter_type,duration','nullable','array:address,city,place_id,latitude,longitude'],
            'pickup_location.address'=>['required_with:pickup_location','string','max:500'],
            'dropoff_location'=>['nullable','array:address,city,place_id,latitude,longitude'],
            'dropoff_location.address'=>['required_with:dropoff_location','string','max:500'],
            'package_id'=>['required_if:charter_type,duration','nullable','uuid'],
        ])->validate();
        $d['country_code']=strtoupper($d['country_code']); $d['city']=trim($d['city']);
        $d['luggage']=(int)($d['luggage']??0); $d['passengers']=(int)$d['passengers']; $d['bus_count']=(int)$d['bus_count'];
        $d['route_estimate']=null;
        if ($d['charter_type']==='duration') {
            $p=DB::table('rt_bus_packages')->where('id',$d['package_id'])->where('is_active',true)->first();
            if(!$p) BusInventory::fail('package_id','Select an active bus package.');
            $start=CarbonImmutable::parse($d['pickup_at'])->utc();
            $this->inventory->lead('charter',$start->toIso8601String());
            if($p->duration_type==='fixed') {
                $end=$start->addMinutes((int)$p->duration_minutes);
                if(!empty($d['end_at']) && !$end->equalTo(CarbonImmutable::parse($d['end_at']))) BusInventory::fail('end_at','End must match package.');
            } else {
                if(empty($d['end_at'])) BusInventory::fail('end_at','End is required.');
                $end=CarbonImmutable::parse($d['end_at'])->utc();
                $minutes=($end->timestamp-$start->timestamp)/60;
                if($minutes<(int)$p->min_duration_minutes || $minutes>(int)$p->max_duration_minutes || floor($minutes)!=$minutes) BusInventory::fail('end_at','Duration outside package limits.');
            }
            $d['pickup_at']=$start->toIso8601String(); $d['end_at']=$end->toIso8601String();
            $d['package']=['id'=>$p->id,'name_en'=>$p->name_en,'name_ar'=>$p->name_ar,'duration_type'=>$p->duration_type];
            $d['dropoff_location']=$d['dropoff_location']??$d['pickup_location'];
        } else {
            // JourneyInput enforces exact trip sizes/schedule. Pass a capped passenger count only
            // for parsing; actual whole-group capacity is checked across all allocated buses.
            $parsed=$this->journeys->normalize(array_replace($raw,['service_type'=>'chauffeur','trip_type'=>$d['charter_type'],'passengers'=>min(100,$d['passengers']),'luggage'=>0]));
            $d['pickup_at']=$parsed['pickup_at'];
            $this->inventory->lead('charter',$d['pickup_at']);
            $trips=$parsed['journey']['trips']; $last=end($trips);
            $d['trips']=$trips; $d['stops']=$parsed['journey']['stops']; $d['pickup_location']=$trips[0]['from']; $d['dropoff_location']=$last['to'];
            // Charter occupies the whole bus throughout the requested itinerary, including waiting.
            // An explicit end is needed to avoid pretending the bus is available between legs.
            if(empty($d['end_at'])) BusInventory::fail('end_at','Specify the final expected drop-off date and time.');
            $d['end_at']=BusInventory::utc($d['end_at']);
            if(CarbonImmutable::parse($d['end_at'])->lte(CarbonImmutable::parse($last['departure_at'])) || ($last['requested_arrival_at'] && CarbonImmutable::parse($d['end_at'])->lt(CarbonImmutable::parse($last['requested_arrival_at'])))) BusInventory::fail('end_at','End must follow the last departure and arrival.');
            if($estimate) $d['route_estimate']=$this->routes->estimate($parsed['legs']);
        }
        $minutes=(CarbonImmutable::parse($d['end_at'])->timestamp-CarbonImmutable::parse($d['pickup_at'])->timestamp)/60;
        if($minutes<=0 || $minutes>43200 || floor($minutes)!=$minutes) BusInventory::fail('end_at','Charter duration must be whole minutes, at most 30 days.');
        return $d;
    }
    public function seat(array $raw): array
    {
        $d=Validator::make($raw,[
            'country_code'=>['required','regex:/^[A-Za-z]{2}$/'],
            'from_city'=>['required','string','max:120'],'to_city'=>['required','string','max:120'],
            'from_address'=>['nullable','string','max:500'],'to_address'=>['nullable','string','max:500'],
            'pickup_at'=>['required','date_format:'.BusInventory::DATE],
            'latest_pickup_at'=>['nullable','date_format:'.BusInventory::DATE],
            'passengers'=>['required','integer','min:1','max:'.config('transportation_bus.max_seats',100)],
            'luggage'=>['nullable','integer','min:0','max:100'],'currency'=>['required',Rule::in(BusInventory::CURRENCIES)],
        ])->validate();
        $d['country_code']=strtoupper($d['country_code']); $d['from_city']=trim($d['from_city']); $d['to_city']=trim($d['to_city']);
        $d['pickup_at']=BusInventory::utc($d['pickup_at']);
        $this->inventory->lead('seat',$d['pickup_at']);
        $d['latest_pickup_at']=!empty($d['latest_pickup_at'])?BusInventory::utc($d['latest_pickup_at']):CarbonImmutable::parse($d['pickup_at'])->addHours(6)->toIso8601String();
        $hours=CarbonImmutable::parse($d['latest_pickup_at'])->timestamp-CarbonImmutable::parse($d['pickup_at'])->timestamp;
        if($hours<0 || $hours>86400) BusInventory::fail('latest_pickup_at','Search window must be up to 24 hours.');
        $d['passengers']=(int)$d['passengers']; $d['luggage']=(int)($d['luggage']??0);
        return $d;
    }
}
