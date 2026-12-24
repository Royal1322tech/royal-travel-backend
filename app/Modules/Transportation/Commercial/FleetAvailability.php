<?php
namespace App\Modules\Transportation\Commercial;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class FleetAvailability
{
    public function candidates(array $journey)
    {
        $day=CarbonImmutable::parse($journey['pickup_at'])->toDateString();
        $q=DB::table('rt_vehicles as v')->join('rt_transport_providers as p','p.id','=','v.provider_id')
            ->join('rt_transport_vehicle_categories as c','c.code','=','v.vehicle_class')
            ->where('v.approval_status','approved')->where('v.operation_status','available')->where('v.status','active')
            ->where('p.status','active')->where('c.is_active',true)->where('v.seats','>=',$journey['passengers'])
            ->whereDate('v.registration_expires_at','>=',$day)->whereDate('v.insurance_expires_at','>=',$day)
            ->whereExists(function($q) use($journey) {
                $q->selectRaw('1')->from('rt_transport_coverage_areas as a')->whereColumn('a.provider_id','p.id')
                  ->where('a.is_active',true)->where('a.country_code',$journey['country_code'])
                  ->whereRaw('lower(a.city)=lower(?)',[$journey['city']]);
            });
        if ($journey['luggage']>0) $q->where('v.luggage_capacity','>=',$journey['luggage']);
        if ($journey['category_code']) $q->where('v.vehicle_class',$journey['category_code']);
        return $q->select('v.id','v.provider_id','v.brand','v.model','v.manufacturing_year','v.seats','v.luggage_capacity','v.air_conditioning','v.vehicle_class','c.name_en as category_en','c.name_ar as category_ar');
    }

    public static function snapshot(object $v): array
    {
        return ['id'=>$v->id,'brand'=>$v->brand,'model'=>$v->model,'year'=>$v->manufacturing_year,'seats'=>(int)$v->seats,
            'luggage_capacity'=>$v->luggage_capacity,'air_conditioning'=>$v->air_conditioning,'category_code'=>$v->vehicle_class,
            'category_en'=>$v->category_en,'category_ar'=>$v->category_ar];
    }

    public function windows(array $j,?array $estimate,?array $ends=null): array
    {
        if ($j['service_type']==='book_your_car') return [['start'=>$j['pickup_at'],'end'=>$j['dropoff_at']]];
        $windows=[];
        foreach ($j['journey']['trips'] as $i=>$leg) {
            $start=CarbonImmutable::parse($leg['departure_at']);
            $estimatedEnd=isset($estimate['legs'][$i]['duration_seconds'])?$start->addSeconds((int)$estimate['legs'][$i]['duration_seconds']):null;
            // Unknown route duration: test the pickup instant only, not guaranteed availability.
            $end=isset($ends[$i])?CarbonImmutable::parse($ends[$i]):($estimatedEnd??$start->addMinute());
            if ($estimatedEnd && $end->lt($estimatedEnd) && $ends===null) $end=$estimatedEnd;
            if ($end->lte($start) || ($ends!==null && isset($j['journey']['trips'][$i+1]) && $end->gt(CarbonImmutable::parse($j['journey']['trips'][$i+1]['departure_at'])))) {
                throw \Illuminate\Validation\ValidationException::withMessages(['ends_at'=>['Trip windows must be chronological and non-overlapping.']]);
            }
            $windows[]=['start'=>$start->toIso8601String(),'end'=>$end->utc()->toIso8601String()];
        }
        return $windows;
    }

    public function free(string $vehicle,?string $driver,array $windows,int $buffer=0,array $ignoreBlockIds=[]): bool
    {
        foreach ($windows as $w) {
            $start=CarbonImmutable::parse($w['start'])->subMinutes($buffer);
            $end=CarbonImmutable::parse($w['end'])->addMinutes($buffer);
            $assign=DB::table('rt_transport_assignments')->whereNotIn('status',['cancelled','canceled','rejected','released','completed'])
                ->where('starts_at','<',$end)->where('ends_at','>',$start)
                ->where(fn($q)=>$q->where('vehicle_id',$vehicle)->when($driver,fn($q)=>$q->orWhere('driver_id',$driver)));
            if ($assign->exists()) return false;
            $blocks=DB::table('rt_transport_commercial_blocks')->whereNull('released_at')
                ->where(fn($q)=>$q->whereNull('expires_at')->orWhere('expires_at','>',now()))
                ->when($ignoreBlockIds!==[],fn($q)=>$q->whereNotIn('id',$ignoreBlockIds))
                ->where('starts_at','<',$end)->where('ends_at','>',$start)
                ->where(fn($q)=>$q->where('vehicle_id',$vehicle)->when($driver,fn($q)=>$q->orWhere('driver_id',$driver)));
            if ($blocks->exists()) return false;
        }
        return true;
    }

    public function drivers(object $vehicle,array $windows,int $buffer,array $ignoreBlockIds=[]): array
    {
        $first=collect($windows)->min('start'); $last=collect($windows)->max('end');
        $day=CarbonImmutable::parse($last)->toDateString();
        if (!DB::table('rt_vehicles')->where('id',$vehicle->id)->whereDate('registration_expires_at','>=',$day)->whereDate('insurance_expires_at','>=',$day)->exists()) return [];
        $drivers=DB::table('rt_drivers as d')->join('rt_transport_fleet_assignments as a','a.driver_id','=','d.id')
            ->where('a.vehicle_id',$vehicle->id)->where('a.provider_id',$vehicle->provider_id)->where('d.provider_id',$vehicle->provider_id)
            ->where('a.status','active')->where('d.approval_status','approved')->where('d.status','active')->where('d.operation_status','available')
            ->whereDate('d.license_expires_at','>=',$day)
            ->where(fn($q)=>$q->whereNull('a.starts_at')->orWhere('a.starts_at','<=',$first))
            ->where(fn($q)=>$q->whereNull('a.ends_at')->orWhere('a.ends_at','>=',$last))
            ->select('d.id','d.full_name')->distinct()->get();
        return $drivers->filter(fn($d)=>$this->free($vehicle->id,$d->id,$windows,$buffer,$ignoreBlockIds))->values()->all();
    }
}
