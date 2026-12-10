<?php

return [
    /*
    | La regional que compra y recibe los precintos. Las demas regionales
    | reutilizan la tabla cities y reciben por traslado.
    */
    'main_city' => 'BOGOTA',

    'packaging' => [
        'P_CORREA' => 'BOLSA',
        'P_BOTELLA' => 'CAJA',
    ],

    'packages' => [
        'P_CORREA' => 15,
        'P_BOTELLA' => 41,
    ],

    /*
    | Valores de referencia del libro Excel para validar la importacion.
    | Se muestran en el reporte y en el tablero.
    */
    'reference_stock' => [
        'P_BOTELLA' => [
            'BOGOTA' => -407,
            'MEDELLIN' => 9,
            'BARRANQUILLA' => 150,
            'CALI' => 194,
        ],
        'P_CORREA' => [
            'BOGOTA' => 309,
            'MEDELLIN' => 107,
            'BARRANQUILLA' => 100,
            'CALI' => 114,
        ],
    ],

    'reference_purchases' => [
        'P_BOTELLA' => 1063,
        'P_CORREA' => 2503,
    ],

    /*
    | Fecha usada para los conteos fisicos que vienen de la hoja PRODUCTOS.
    */
    'count_date' => env('PRECINTO_COUNT_DATE', '2026-12-02'),
];
