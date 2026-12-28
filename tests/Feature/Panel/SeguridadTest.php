<?php

use App\Http\Middleware\SecurityHeaders;

it('manda las cabeceras de seguridad en todas las respuestas', function (string $ruta) {
    $this->get($ruta)
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('X-XSS-Protection', '0')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()')
        ->assertHeader('Content-Security-Policy', SecurityHeaders::CSP)
        ->assertHeaderMissing('X-Powered-By');
})->with(['/', '/admin/login', '/ruta-que-no-existe']);

it('no manda HSTS fuera de producción ni sin HTTPS', function () {
    $this->get('/admin/login')->assertHeaderMissing('Strict-Transport-Security');

    app()->detectEnvironment(fn () => 'production');
    $this->get('http://localhost/admin/login')->assertHeaderMissing('Strict-Transport-Security');
});

it('manda HSTS en producción cuando la petición llega por HTTPS', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->get('https://localhost/admin/login')->assertHeader('Strict-Transport-Security');
});

it('la sesión caduca a los 30 minutos y se cierra con el navegador', function () {
    expect(config('session.lifetime'))->toBeLessThanOrEqual(30)
        ->and(config('session.expire_on_close'))->toBeTrue();
});
