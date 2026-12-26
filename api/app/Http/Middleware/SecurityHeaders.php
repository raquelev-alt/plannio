<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");
        $response->headers->set('Cache-Control', 'no-store, private');
        // El modo de prueba siempre viaja en la respuesta para que la web lo marque como DEMO.
        if (config('plannio.force_fake_connectors') || config('plannio.ai.fake')) {
            $response->headers->set('X-Plannio-Demo', '1');
        }

        return $response;
    }
}
