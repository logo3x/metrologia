<?php

use App\Support\Nit;

it('calcula el dígito de verificación de NIT reales', function (string $nit, int $digito) {
    expect(Nit::digitoVerificacion($nit))->toBe($digito);
})->with([
    'DIAN' => ['800197268', 4],
    'Ecopetrol' => ['899999068', 1],
    'Bancolombia' => ['890903938', 8],
    'Davivienda' => ['860034313', 7],
]);

it('lee el NIT con o sin puntos y dígito', function (string $texto, ?array $esperado) {
    expect(Nit::leer($texto))->toBe($esperado);
})->with([
    ['899.999.068-1', ['899999068', 1]],
    ['899999068', ['899999068', null]],
    [' 899 999 068 - 1', ['899999068', 1]],
    ['899999068-12', null],
    ['ABC', null],
    ['123', null],
]);

it('formatea el NIT con puntos y dígito', function () {
    expect(Nit::formatear('899999068'))->toBe('899.999.068-1');
});

it('prepara el NIT del laboratorio para imprimirlo en los documentos', function (?string $configurado, ?string $impreso) {
    expect(Nit::paraMostrar($configurado))->toBe($impreso);
})->with([
    ['900179369-6', '900.179.369-6'],
    ['900.179.369-6', '900.179.369-6'],
    ['900179369', '900.179.369-6'],
    ['NIT en trámite', 'NIT en trámite'],
    ['', null],
    [null, null],
]);
