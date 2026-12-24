<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
final class EnsureTransportationBusEnabled
{
    public function handle(Request $request,Closure $next)
    {
        if(!config('transportation_bus.enabled')) return response()->json(['code'=>'TRANSPORTATION_BUS_DISABLED','message'=>'Bus enquiries are temporarily unavailable.'],503);
        return $next($request);
    }
}
