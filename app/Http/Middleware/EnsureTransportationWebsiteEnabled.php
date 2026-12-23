<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureTransportationWebsiteEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('transportation.enabled'), 503, 'Transportation registration is currently unavailable.');
        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }
}
