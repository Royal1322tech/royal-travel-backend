<?php
namespace App\Modules\Transportation\Commercial;

use Illuminate\Http\Client\{Pool, Response};
use Illuminate\Support\Facades\Http;

final class RouteEstimator
{
    private function waypoint(array $point): ?array
    {
        if (!empty($point['place_id'])) return ['placeId'=>$point['place_id']];
        if (isset($point['latitude'],$point['longitude'])) return ['location'=>['latLng'=>['latitude'=>(float)$point['latitude'],'longitude'=>(float)$point['longitude']]]];
        // Ambiguous typed addresses are valid for a manual request, but not for
        // an automatic monetary estimate. Select an authoritative map location.
        return null;
    }

    // Only server-computed distances may drive a displayed estimate. No key or
    // failed/partial route => manual quotation, never a zero-distance price.
    public function estimate(array $legs): ?array
    {
        $key=config('transportation_commercial.routes_key');
        if (!$key || !$legs) return null;
        $bodies=[];
        foreach ($legs as $leg) {
            $from=$this->waypoint($leg['from']); $to=$this->waypoint($leg['to']);
            if (!$from || !$to) return null;
            $bodies[(string)$leg['sequence']]=['origin'=>$from,'destination'=>$to,
                'travelMode'=>'DRIVE','routingPreference'=>'TRAFFIC_UNAWARE','computeAlternativeRoutes'=>false];
        }
        $results=[]; $total=0;
        try {
            $responses=Http::pool(function(Pool $pool) use($bodies,$key) {
                foreach ($bodies as $sequence=>$body) {
                    $pool->as((string)$sequence)->connectTimeout(2)->timeout(4)->withHeaders([
                        'X-Goog-Api-Key'=>$key,'X-Goog-FieldMask'=>'routes.distanceMeters,routes.duration',
                    ])->post('https://routes.googleapis.com/directions/v2:computeRoutes',$body);
                }
            },3);
            foreach ($legs as $leg) {
                $response=$responses[(string)$leg['sequence']]??null;
                if (!$response instanceof Response || !$response->successful()) return null;
                $route=$response->json('routes.0'); $meters=$route['distanceMeters']??null; $duration=$route['duration']??'';
                if (!is_int($meters)||$meters<=0||$meters>20000000||!preg_match('/^(\d+)(?:\.\d+)?s$/',$duration,$m)) return null;
                $seconds=(int)$m[1]+1;
                if ($seconds<=0 || $seconds>1209600) return null;
                $results[]=['sequence'=>$leg['sequence'],'distance_meters'=>$meters,'duration_seconds'=>$seconds];
                $total+=$meters;
            }
        } catch (\Throwable) { return null; }
        return ['distance_meters'=>$total,'legs'=>$results,'source'=>'google_routes','estimated'=>true];
    }
}
