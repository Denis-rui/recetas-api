<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Enlaces públicos de recetas
    |--------------------------------------------------------------------------
    |
    | El esquema debe coincidir con "expo.scheme" de la app móvil. La huella
    | SHA-256 debe corresponder a la clave con la que se firma el APK; se
    | publica en /.well-known/assetlinks.json para verificar el App Link.
    |
    */

    'esquema_app' => env('ENLACES_ESQUEMA_APP', 'quepreparamos'),

    'android_package' => env('ENLACES_ANDROID_PACKAGE', 'com.quepreparamos.app'),

    'android_sha256' => array_values(array_filter(array_map(
        fn (string $huella): string => strtoupper(trim($huella)),
        explode(',', (string) env('ENLACES_ANDROID_SHA256', '5D:24:C0:C7:9D:88:A7:12:B7:F4:7B:CF:D0:E6:E6:AD:98:37:58:2E:6C:06:97:FD:CE:88:90:00:49:26:39:74')),
    ))),
];
