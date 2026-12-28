<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeceras de seguridad en todas las respuestas. La CSP es mínima a
 * propósito: los scripts no se limitan porque Livewire y Alpine los necesitan
 * en línea.
 */
class SecurityHeaders
{
    public const CSP = "base-uri 'self'; object-src 'none'; frame-ancestors 'self'; form-action 'self'";

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        // El filtro XSS de los navegadores viejos causaba más problemas que los que evitaba.
        $response->headers->set('X-XSS-Protection', '0');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        // El modo campo (PWA) usará la cámara para fotos de recepción: se
        // habilitará solo en esa ruta cuando exista.
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $response->headers->set('Content-Security-Policy', self::CSP);
        $response->headers->remove('X-Powered-By');
        header_remove('X-Powered-By');

        // HSTS solo en producción y si la petición ya llegó por HTTPS: en
        // desarrollo dejaría el navegador forzando HTTPS en localhost.
        if (app()->isProduction() && $request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
