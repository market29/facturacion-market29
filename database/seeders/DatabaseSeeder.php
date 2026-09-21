<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Product;
use App\Models\Resolution;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::updateOrCreate(['email' => env('ADMIN_EMAIL', 'admin@market29.dev')], [
            'name' => 'Deryan Monsalve', 'password' => Hash::make(env('ADMIN_PASSWORD', 'market29')), 'email_verified_at' => now(),
        ]);

        // Placeholder: se completa en Configuración → Empresa con el RUT
        Company::firstOrCreate([], [
            'tipo_persona' => '2', 'tipo_documento' => '31', 'nit' => '000000000', 'dv' => '0',
            'razon_social' => 'MARKET29', 'nombre_comercial' => 'MARKET29.dev', 'regimen' => '49', 'responsabilidades' => 'R-99-PN',
            'tributo' => 'ZZ', 'direccion' => 'Bucaramanga', 'municipio' => '68001', 'telefono' => '', 'email' => env('ADMIN_EMAIL', 'admin@market29.dev'),
        ]);

        // Numeración genérica que la DIAN entrega para el set de pruebas
        $prueba = ['numero' => '18760000001', 'fecha_desde' => '2019-01-19', 'fecha_hasta' => '2030-01-19'];
        foreach ([
            ['tipo' => '01', 'prefijo' => 'SETP', 'desde' => 990000000, 'hasta' => 995000000, 'consecutivo' => 990000000, 'clave_tecnica' => 'fc8eac422eba16e22ffd8c6f94b3f40a6e38162c'] + $prueba,
            ['tipo' => '91', 'prefijo' => 'NC', 'desde' => 1, 'hasta' => 999999, 'consecutivo' => 1],
            ['tipo' => '92', 'prefijo' => 'ND', 'desde' => 1, 'hasta' => 999999, 'consecutivo' => 1],
            ['tipo' => '05', 'prefijo' => 'DS', 'desde' => 1, 'hasta' => 999999, 'consecutivo' => 1] + $prueba,
            ['tipo' => '95', 'prefijo' => 'NDS', 'desde' => 1, 'hasta' => 999999, 'consecutivo' => 1],
        ] as $r) {
            Resolution::firstOrCreate(['tipo' => $r['tipo'], 'ambiente' => 'habilitacion'], $r);
        }

        Product::firstOrCreate(['nombre' => 'Desarrollo web'], ['codigo' => 'WEB', 'precio' => 1500000, 'iva' => null, 'unidad' => '94']);
        Product::firstOrCreate(['nombre' => 'Diseño de marca'], ['codigo' => 'BRAND', 'precio' => 800000, 'iva' => null, 'unidad' => '94']);
        Product::firstOrCreate(['nombre' => 'Soporte y mantenimiento (hora)'], ['codigo' => 'SOP', 'precio' => 90000, 'iva' => null, 'unidad' => 'HUR']);
    }
}
