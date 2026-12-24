<?php
namespace App\Modules\Transportation\Commercial;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\{Rule, ValidationException};

final class JourneyInput
{
    private const DATE = ['required','date_format:Y-m-d\TH:i:sP'];
    private const OPTIONAL_DATE = ['nullable','date_format:Y-m-d\TH:i:sP'];
    private function fail(string $field,string $message): never { throw ValidationException::withMessages([$field=>[$message]]); }
    private function utc(string $time): string { return CarbonImmutable::parse($time)->utc()->toIso8601String(); }

    private function pointRules(string $key): array
    {
        return [
            $key=>['required','array:address,place_id,latitude,longitude,city'],
            "$key.address"=>['required','string','max:500'],
            "$key.place_id"=>['nullable','string','max:255'],
            "$key.latitude"=>['nullable','required_with:'.$key.'.longitude','numeric','between:-90,90'],
            "$key.longitude"=>['nullable','required_with:'.$key.'.latitude','numeric','between:-180,180'],
            "$key.city"=>['nullable','string','max:120'],
        ];
    }

    public function normalize(array $input): array
    {
        $base=Validator::make($input,[
            'service_type'=>['required',Rule::in(['book_your_car','chauffeur'])],
            'country_code'=>['required','regex:/^[A-Za-z]{2}$/'],
            'city'=>['required','string','max:120'],
            'passengers'=>['required','integer','min:1','max:100'],
            'luggage'=>['nullable','integer','min:0','max:100'],
            'vehicle_category_id'=>['nullable','uuid',Rule::exists('rt_transport_vehicle_categories','id')->where('is_active',true)],
            'currency'=>['required',Rule::in(['USD','SAR','EGP'])],
        ])->validate();
        $base['country_code']=strtoupper($base['country_code']);
        $base['city']=trim($base['city']); $base['passengers']=(int)$base['passengers']; $base['luggage']=(int)($base['luggage']??0);
        $base['category_code']=isset($base['vehicle_category_id'])?DB::table('rt_transport_vehicle_categories')->where('id',$base['vehicle_category_id'])->value('code'):null;
        if ($base['service_type']==='book_your_car') {
            $d=Validator::make($input,[
                'rental_package_id'=>['required','uuid'],
                'pickup_at'=>self::DATE,'dropoff_at'=>self::OPTIONAL_DATE,
                'different_dropoff'=>['sometimes','boolean'],
                ...$this->pointRules('pickup_location'),
                ...(!empty($input['different_dropoff'])?$this->pointRules('dropoff_location'):[]),
                'trip_type'=>['prohibited'],'trips'=>['prohibited'],'stops'=>['prohibited'],
            ])->validate();
            $package=DB::table('rt_transport_rental_packages')->where('id',$d['rental_package_id'])->where('is_active',true)->first();
            if (!$package) $this->fail('rental_package_id','Rental package is inactive or unavailable.');
            $start=CarbonImmutable::parse($d['pickup_at'])->utc();
            if ($package->duration_type==='fixed') {
                $end=$start->addMinutes((int)$package->duration_minutes);
                if (!empty($d['dropoff_at']) && !$end->equalTo(CarbonImmutable::parse($d['dropoff_at']))) $this->fail('dropoff_at','Drop-off must match the selected package.');
            } else {
                if (empty($d['dropoff_at'])) $this->fail('dropoff_at','Specify the end of the rental.');
                $end=CarbonImmutable::parse($d['dropoff_at'])->utc();
                $minutes=($end->timestamp-$start->timestamp)/60;
                if ($minutes<(int)$package->min_duration_minutes || $minutes>(int)$package->max_duration_minutes || floor($minutes)!=$minutes) $this->fail('dropoff_at','Duration outside package limits or not a whole minute.');
            }
            if (!$end->gt($start)) $this->fail('dropoff_at','End must follow start.');
            return $base+['trip_type'=>null,'rental_package_id'=>$package->id,'pickup_at'=>$start->toIso8601String(),'dropoff_at'=>$end->toIso8601String(),
                'journey'=>['package'=>['id'=>$package->id,'name_en'=>$package->name_en,'name_ar'=>$package->name_ar,'duration_type'=>$package->duration_type],
                    'duration_minutes'=>intdiv($end->timestamp-$start->timestamp,60),'pickup_location'=>$d['pickup_location'],
                    'dropoff_location'=>!empty($d['different_dropoff'])?$d['dropoff_location']:$d['pickup_location']],
                'legs'=>[]];
        }
        $mode=Validator::make($input,['trip_type'=>['required',Rule::in(['one_way','round_trip','multi_city'])],'rental_package_id'=>['prohibited']])->validate()['trip_type'];
        $legs=[]; $stops=null;
        if ($mode==='multi_city') {
            $d=Validator::make($input,[
                'trips'=>['prohibited'],'stops'=>['required','array','list','min:3','max:'.config('transportation_commercial.max_stops',10)],
                'stops.*'=>['required','array:address,place_id,latitude,longitude,city,departure_at,arrival_at'],
                'stops.*.address'=>['required','string','max:500'],'stops.*.place_id'=>['nullable','string','max:255'],
                'stops.*.latitude'=>['nullable','required_with:stops.*.longitude','numeric','between:-90,90'],
                'stops.*.longitude'=>['nullable','required_with:stops.*.latitude','numeric','between:-180,180'],
                'stops.*.city'=>['nullable','string','max:120'],
                'stops.*.departure_at'=>self::OPTIONAL_DATE,'stops.*.arrival_at'=>self::OPTIONAL_DATE,
            ])->validate();
            $stops=$d['stops']; $last=count($stops)-1;
            foreach ($stops as $i=>&$stop) {
                foreach (['departure_at','arrival_at'] as $field) if (!empty($stop[$field])) $stop[$field]=$this->utc($stop[$field]);
                if ($i<$last && empty($stop['departure_at'])) $this->fail("stops.$i.departure_at",'Departure time is required for every non-final stop.');
                if ($i===$last && !empty($stop['departure_at'])) $this->fail("stops.$i.departure_at",'Final stop has arrival time only.');
                if ($i>0 && !empty($stop['arrival_at']) && CarbonImmutable::parse($stop['arrival_at'])->lte(CarbonImmutable::parse($stops[$i-1]['departure_at']))) $this->fail("stops.$i.arrival_at",'Arrival must follow the previous departure.');
                if (!empty($stop['arrival_at'])&&!empty($stop['departure_at'])&&CarbonImmutable::parse($stop['departure_at'])->lt(CarbonImmutable::parse($stop['arrival_at']))) $this->fail("stops.$i.departure_at",'Departure cannot precede arrival.');
            }
            unset($stop);
            for ($i=0;$i<$last;$i++) {
                $from=$stops[$i]; $to=$stops[$i+1]; $departure=$from['departure_at'];
                foreach (['arrival_at','departure_at'] as $f) { unset($from[$f],$to[$f]); }
                $legs[]=['sequence'=>$i+1,'from'=>$from,'to'=>$to,'departure_at'=>$departure,'requested_arrival_at'=>$stops[$i+1]['arrival_at']??null];
            }
        } else {
            $size=$mode==='round_trip'?2:1;
            $d=Validator::make($input,[
                'stops'=>['prohibited'],'trips'=>['required','array','list','size:'.$size],
                'trips.*'=>['required','array:sequence,from,to,departure_at,arrival_at,flight_number'],
                'trips.*.sequence'=>['sometimes','integer','min:1','max:2'],
                ...$this->pointRules('trips.*.from'),...$this->pointRules('trips.*.to'),
                'trips.*.departure_at'=>self::DATE,'trips.*.arrival_at'=>self::OPTIONAL_DATE,
                'trips.*.flight_number'=>['nullable','string','max:20'],
            ])->validate();
            foreach ($d['trips'] as $i=>$trip) $legs[]=['sequence'=>$i+1,'from'=>$trip['from'],'to'=>$trip['to'],
                'departure_at'=>$this->utc($trip['departure_at']),'requested_arrival_at'=>empty($trip['arrival_at'])?null:$this->utc($trip['arrival_at']),
                'flight_number'=>$trip['flight_number']??null];
        }
        foreach ($legs as $i=>$leg) {
            $time=CarbonImmutable::parse($leg['departure_at']);
            if ($i>0 && $time->lte(CarbonImmutable::parse($legs[$i-1]['departure_at']))) $this->fail('trips','Trip departures must be chronological.');
            if ($leg['requested_arrival_at']!==null) {
                $arrival=CarbonImmutable::parse($leg['requested_arrival_at']);
                if ($arrival->lte($time) || (isset($legs[$i+1]) && $arrival->gt(CarbonImmutable::parse($legs[$i+1]['departure_at'])))) $this->fail('trips','Arrival times conflict with the schedule.');
            }
        }
        return $base+['trip_type'=>$mode,'rental_package_id'=>null,'pickup_at'=>$legs[0]['departure_at'],'dropoff_at'=>null,
            'journey'=>['trips'=>$legs,'stops'=>$stops],'legs'=>$legs];
    }
}
