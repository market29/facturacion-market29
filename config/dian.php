<?php

return [
    // habilitacion | produccion
    'env' => env('DIAN_ENV', 'habilitacion'),
    'software_id' => env('DIAN_SOFTWARE_ID'),
    'pin' => env('DIAN_SOFTWARE_PIN'),
    'test_set_id' => env('DIAN_TEST_SET_ID'),
    'cert_path' => env('DIAN_CERT_PATH') ?: base_path('insumos/certificado.p12'),
    'cert_password' => env('DIAN_CERT_PASSWORD'),
];
