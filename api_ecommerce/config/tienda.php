<?php

return [
    // Datos del emisor que se imprimen en el recibo y que la factura no guarda.
    'direccion' => env('TIENDA_DIRECCION'),
    'ciudad'    => env('TIENDA_CIUDAD'),
    'telefono'  => env('TIENDA_TELEFONO'),
    'correo'    => env('TIENDA_CORREO'),
    'actividad' => env('TIENDA_ACTIVIDAD'),
    'sucursal'  => env('TIENDA_SUCURSAL'),

    // Ruta del logo dentro de /public.
    'logo'      => env('TIENDA_LOGO', 'img/logo-tienda.png'),
];