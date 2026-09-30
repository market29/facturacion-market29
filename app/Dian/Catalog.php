<?php

namespace App\Dian;

/** Tablas de códigos del anexo técnico DIAN. */
class Catalog
{
    const TIPOS = [
        '01' => 'Factura electrónica de venta',
        '91' => 'Nota crédito',
        '92' => 'Nota débito',
        '05' => 'Documento soporte',
        '95' => 'Nota de ajuste a documento soporte',
    ];

    // ponytail: prefijo de archivo de la nota de ajuste DS no documentado; si la DIAN lo rechaza cambiar aquí
    const ARCHIVO = ['01' => 'fv', '91' => 'nc', '92' => 'nd', '05' => 'ds', '95' => 'nds'];

    const IDENTIFICACION = [
        '13' => 'Cédula de ciudadanía', '31' => 'NIT', '22' => 'Cédula de extranjería', '41' => 'Pasaporte',
        '42' => 'Documento de identificación extranjero', '47' => 'PEP', '50' => 'NIT de otro país', '91' => 'NUIP',
        '11' => 'Registro civil', '12' => 'Tarjeta de identidad', '21' => 'Tarjeta de extranjería',
    ];

    const REGIMEN = ['48' => 'Responsable de IVA', '49' => 'No responsable de IVA'];

    const RESPONSABILIDADES = [
        'O-13' => 'Gran contribuyente', 'O-15' => 'Autorretenedor', 'O-23' => 'Agente de retención IVA',
        'O-47' => 'Régimen simple de tributación', 'R-99-PN' => 'No aplica – Otros',
    ];

    const MEDIOS_PAGO = [
        '10' => 'Efectivo', '47' => 'Transferencia bancaria', '31' => 'Transferencia débito', '42' => 'Consignación bancaria', '48' => 'Tarjeta crédito',
        '49' => 'Tarjeta débito', '20' => 'Cheque', '1' => 'Instrumento no definido', 'ZZZ' => 'Otro',
    ];

    const PAISES = [
        'CO' => 'Colombia', 'AR' => 'Argentina', 'BO' => 'Bolivia', 'BR' => 'Brasil', 'CA' => 'Canadá', 'CL' => 'Chile', 'CR' => 'Costa Rica',
        'DE' => 'Alemania', 'DO' => 'República Dominicana', 'EC' => 'Ecuador', 'ES' => 'España', 'FR' => 'Francia', 'GB' => 'Reino Unido',
        'GT' => 'Guatemala', 'IT' => 'Italia', 'MX' => 'México', 'PA' => 'Panamá', 'PE' => 'Perú', 'PT' => 'Portugal', 'PY' => 'Paraguay',
        'US' => 'Estados Unidos', 'UY' => 'Uruguay', 'VE' => 'Venezuela',
    ];

    const MONEDAS = ['COP' => 'Peso colombiano', 'USD' => 'Dólar estadounidense', 'EUR' => 'Euro', 'GBP' => 'Libra esterlina', 'MXN' => 'Peso mexicano', 'CLP' => 'Peso chileno', 'PEN' => 'Sol peruano', 'ARS' => 'Peso argentino', 'BRL' => 'Real brasileño', 'CAD' => 'Dólar canadiense'];

    /** Solo códigos de la lista 13.3.6 de la DIAN, que no es la UN/ECE tal cual: su «mes» es LUN (MON y E48 no existen → FAV05). */
    const UNIDADES = [
        '94' => 'Unidad', 'HUR' => 'Hora', 'DAY' => 'Día', 'LUN' => 'Mes',
        'KGM' => 'Kilogramo', 'MTR' => 'Metro', 'LTR' => 'Litro',
    ];

    const CONCEPTOS = [
        '91' => ['1' => 'Devolución parcial de bienes y/o no aceptación parcial del servicio', '2' => 'Anulación de factura electrónica', '3' => 'Rebaja o descuento parcial o total', '4' => 'Ajuste de precio', '5' => 'Otros'],
        '92' => ['1' => 'Intereses', '2' => 'Gastos por cobrar', '3' => 'Cambio del valor', '4' => 'Otros'],
        '95' => ['1' => 'Devolución parcial de los bienes y/o no aceptación parcial del servicio', '2' => 'Anulación del documento soporte', '3' => 'Rebaja o descuento parcial o total', '4' => 'Ajuste de precio', '5' => 'Otros'],
    ];

    public static function municipios(): array
    {
        static $m;

        return $m ??= json_decode(file_get_contents(resource_path('data/municipios.json')), true);
    }

    public static function municipio(string $codigo): array
    {
        return self::municipios()[$codigo] ?? ['m' => '', 'd' => '', 'dc' => substr($codigo, 0, 2)];
    }

    /** Dígito de verificación (algoritmo DIAN). */
    public static function dv(string $nit): string
    {
        $pesos = [3, 7, 13, 17, 19, 23, 29, 37, 41, 43, 47, 53, 59, 67, 71];
        $suma = 0;
        foreach (str_split(strrev(preg_replace('/\D/', '', $nit))) as $i => $d) {
            $suma += (int) $d * $pesos[$i];
        }
        $r = $suma % 11;

        return (string) ($r > 1 ? 11 - $r : $r);
    }

    /** Datos de una parte (empresa o contacto) normalizados para las plantillas XML/PDF. */
    public static function party($x, ?string $prefijo = null): array
    {
        $pais = $x->pais ?? 'CO';
        $m = $pais === 'CO' ? self::municipio((string) $x->municipio) : ['m' => (string) ($x->ciudad ?? ''), 'd' => '', 'dc' => ''];
        $numero = $x->nit ?? $x->numero;

        return [
            'tipo_persona' => $x->tipo_persona,
            'tipo_documento' => $x->tipo_documento,
            'numero' => $numero,
            'dv' => $x->tipo_documento === '31' ? ($x->dv ?: self::dv($numero)) : null,
            'nombre' => $x->razon_social ?? $x->nombre,
            'nombre_comercial' => $x->nombre_comercial ?? null,
            'regimen' => $x->regimen,
            'responsabilidades' => $x->responsabilidades ?: 'R-99-PN',
            'tributo' => $x->tributo ?? ($x->regimen === '48' ? '01' : 'ZZ'),
            'direccion' => $x->direccion ?: 'Sin dirección',
            'pais' => $pais,
            'pais_nombre' => self::PAISES[$pais] ?? $pais,
            'municipio' => $x->municipio,
            'ciudad' => $m['m'],
            'departamento' => $m['d'],
            'departamento_codigo' => $m['dc'],
            'telefono' => $x->telefono ?: '',
            'email' => $x->email ?: '',
            'matricula' => $x->matricula ?? null,
            'ciiu' => $x->ciiu ?? null,
            'prefijo' => $prefijo,
        ];
    }

    /** Municipios como lista para selects: [{c, n}]. */
    public static function lista(): array
    {
        $out = [];
        foreach (self::municipios() as $c => $m) {
            $out[] = ['c' => $c, 'n' => "{$m['m']}, {$m['d']}"];
        }

        return $out;
    }
}
