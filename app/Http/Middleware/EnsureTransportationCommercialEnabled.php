<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureTransportationCommercialEnabled
{
    public function handle(Request $request,Closure $next): Response
    {
        if (!config('transportation_commercial.enabled')) return response()->json(['message'=>'Transportation booking enquiries are not enabled.','code'=>'TRANSPORTATION_DISABLED'],503);
        return $next($request);
    }
}
