<?php

use App\Enums\ResultadoCalibracion;
use App\Enums\TipoHojaCalculo;
use App\Services\Calibraciones\HojaDeCalculo;
use Illuminate\Validation\ValidationException;

it('arma el presupuesto de incertidumbre de una comparación directa', function () {
    $hoja = new HojaDeCalculo(resolucion: 0.01, incertidumbrePatron: 0.02, kPatron: 2, k: 2);

    $punto = $hoja->calcular([['referencia' => '10', 'lecturas' => ['10,02', '10,04', '10,00']]])[0];

    // u_rep = 0,02/√3; u_res = 0,01/√12; u_pat = 0,02/2; uc = 0,0155456; U = 2·uc = 0,0311 → 0,032.
    expect($punto['promedio'])->toBe(10.02)
        ->and($punto['error'])->toBe(0.02)
        ->and($punto['contribuciones']['repetibilidad'])->toEqualWithDelta(0.0115470054, 1e-9)
        ->and($punto['contribuciones']['resolucion'])->toEqualWithDelta(0.0028867513, 1e-9)
        ->and($punto['contribuciones']['patron'])->toEqualWithDelta(0.01, 1e-12)
        ->and($punto['contribuciones']['histeresis'])->toBeNull()
        ->and($punto['incertidumbre_combinada'])->toEqualWithDelta(0.0155456318, 1e-9)
        ->and($punto['incertidumbre'])->toBe(0.032)
        ->and($punto['conformidad'])->toBeNull();
});

it('suma la histéresis cuando se mide subiendo y bajando', function () {
    $hoja = new HojaDeCalculo(TipoHojaCalculo::Histeresis, resolucion: 0.1);

    $punto = $hoja->calcular([['referencia' => 100, 'lecturas' => [100.2, 100.4], 'lecturas_descenso' => [100.6, 100.6]]])[0];

    // h = |100,6 − 100,3| = 0,3; u_hist = 0,3/√12; uc = √(0,1² + 0,0866² + 0,0289²) = 0,1354; U = 0,2708 → 0,28.
    expect($punto['promedio'])->toBe(100.45)
        ->and($punto['histeresis'])->toBe(0.3)
        ->and($punto['contribuciones']['repetibilidad'])->toEqualWithDelta(0.1, 1e-9)
        ->and($punto['contribuciones']['histeresis'])->toEqualWithDelta(0.0866025404, 1e-9)
        ->and($punto['incertidumbre'])->toBe(0.28)
        ->and(fn () => $hoja->calcular([['referencia' => 100, 'lecturas' => [100.2]]]))->toThrow(ValidationException::class);
});

it('aplica las contribuciones relativas sobre el valor de referencia', function () {
    $hoja = new HojaDeCalculo(contribuciones: [['descripcion' => 'Deriva', 'valor' => 0.1, 'relativa' => true]]);

    $punto = $hoja->calcular([['referencia' => 200, 'lecturas' => [200]]])[0];

    expect($punto['contribuciones']['adicionales'])->toEqualWithDelta(0.2, 1e-12)
        ->and($punto['incertidumbre'])->toBe(0.4);
});

it('decide la conformidad con banda de guarda igual a U', function (float $emp, string $esperado) {
    $hoja = new HojaDeCalculo(resolucion: 0.01, incertidumbrePatron: 0.02, emp: $emp);

    // error 0,02 y U 0,032.
    $punto = $hoja->calcular([['referencia' => 10, 'lecturas' => [10.02, 10.04, 10.00]]])[0];

    expect($punto['conformidad'])->toBe($esperado);
})->with([
    'cabe el error más U' => [0.06, HojaDeCalculo::CONFORME],
    'el error cabe pero U no' => [0.05, HojaDeCalculo::ZONA_DE_GUARDA],
    'el error se pasa' => [0.01, HojaDeCalculo::NO_CONFORME],
]);

it('el resultado es conforme solo si todos los puntos lo son', function () {
    $conforme = ['conformidad' => HojaDeCalculo::CONFORME];
    $guarda = ['conformidad' => HojaDeCalculo::ZONA_DE_GUARDA];

    expect(HojaDeCalculo::resultado([$conforme, $conforme], 1.0))->toBe(ResultadoCalibracion::Conforme)
        ->and(HojaDeCalculo::resultado([$conforme, $guarda], 1.0))->toBe(ResultadoCalibracion::NoConforme)
        ->and(HojaDeCalculo::resultado([$conforme], null))->toBeNull();
});

it('redondea la incertidumbre hacia arriba a dos cifras significativas', function (float $valor, float $esperado) {
    expect(HojaDeCalculo::redondearIncertidumbre($valor))->toBe($esperado);
})->with([
    [0.0234, 0.024],
    [0.03, 0.03],
    [0.030000000000000002, 0.03],
    [1234.0, 1300.0],
    [0.27080128, 0.28],
]);

it('valida los parámetros de la hoja', function (array $datos) {
    expect(fn () => HojaDeCalculo::desdeDatos($datos, TipoHojaCalculo::Comparacion))->toThrow(ValidationException::class);
})->with([
    'resolución negativa' => [['resolucion' => '-0,1']],
    'k fuera de rango' => [['factor_cobertura' => '5']],
    'EMP en cero' => [['emp' => '0']],
]);

it('lee la resolución escrita en el instrumento', function () {
    expect(HojaDeCalculo::primerNumero('0,1 psi'))->toBe(0.1)
        ->and(HojaDeCalculo::primerNumero('1 °C'))->toBe(1.0)
        ->and(HojaDeCalculo::primerNumero('digital'))->toBeNull();
});
