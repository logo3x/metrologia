<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Datos del laboratorio (encabezado del certificado)
    |--------------------------------------------------------------------------
    */

    'nombre' => env('LAB_NOMBRE', 'Laboratorio de Metrología Protexa · Confipetrol'),
    'direccion' => env('LAB_DIRECCION', 'Barrancabermeja, Santander, Colombia'),
    'telefono' => env('LAB_TELEFONO'),
    'correo' => env('LAB_CORREO'),

    /*
    |--------------------------------------------------------------------------
    | Acreditación ONAC (ISO/IEC 17025)
    |--------------------------------------------------------------------------
    |
    | Con número, los certificados de las magnitudes marcadas «En el alcance
    | de la acreditación» lo declaran. El símbolo de acreditado solo sale si
    | el laboratorio pone el archivo autorizado por ONAC en
    | public/images/simbolo-onac.png (no se incluye: su uso lo regula ONAC).
    |
    */

    'acreditacion' => [
        'numero' => env('LAB_ONAC_NUMERO'),
        'norma' => env('LAB_ONAC_NORMA', 'ISO/IEC 17025:2017'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Formato del certificado (sistema de gestión)
    |--------------------------------------------------------------------------
    */

    'certificado' => [
        'codigo_formato' => env('LAB_CERT_FORMATO', 'FT-MET-010'),
        'version' => env('LAB_CERT_VERSION', '01'),
    ],

    'acta' => [
        'codigo_formato' => env('LAB_ACTA_FORMATO', 'FT-MET-005'),
        'version' => env('LAB_ACTA_VERSION', '01'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Verificación pública
    |--------------------------------------------------------------------------
    |
    | URL corta que se imprime en la etiqueta para consultar a mano el código
    | si el QR se daña (p. ej. «metrologia.sytes.net/v»). Si se deja vacía se
    | usa APP_URL.
    |
    */

    'url_corta' => env('LAB_URL_CORTA'),

    /*
    |--------------------------------------------------------------------------
    | Etiquetas
    |--------------------------------------------------------------------------
    |
    | Tamaños en milímetros (ancho × alto) para impresoras térmicas.
    |
    */

    'etiquetas' => [
        'pequena' => ['nombre' => 'Pequeña', 'ancho' => (float) env('LAB_ETIQUETA_PEQUENA_ANCHO', 40), 'alto' => (float) env('LAB_ETIQUETA_PEQUENA_ALTO', 20)],
        'mediana' => ['nombre' => 'Mediana', 'ancho' => (float) env('LAB_ETIQUETA_MEDIANA_ANCHO', 50), 'alto' => (float) env('LAB_ETIQUETA_MEDIANA_ALTO', 25)],
        'grande' => ['nombre' => 'Grande', 'ancho' => (float) env('LAB_ETIQUETA_GRANDE_ANCHO', 70), 'alto' => (float) env('LAB_ETIQUETA_GRANDE_ALTO', 40)],
    ],

    'etiqueta_por_defecto' => env('LAB_ETIQUETA_POR_DEFECTO', 'mediana'),

    /*
    |--------------------------------------------------------------------------
    | Avisos de vencimiento de calibración de los equipos
    |--------------------------------------------------------------------------
    |
    | Días antes de la próxima calibración en que se avisa al cliente. El 0
    | es el aviso del día en que vence.
    |
    */

    'avisos_vencimiento' => array_values(array_map('intval', array_filter(
        explode(',', (string) env('LAB_AVISOS_VENCIMIENTO', '30,15,0')),
        fn (string $dias) => is_numeric(trim($dias)),
    ))),

];
