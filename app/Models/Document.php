<?php

namespace App\Models;

use App\Dian\Catalog;
use Illuminate\Database\Eloquent\Model;

class Document extends Model
{
    protected $guarded = [];

    protected $casts = [
        'lineas' => 'array', 'dian_errores' => 'array', 'fecha' => 'date:Y-m-d', 'vencimiento' => 'date:Y-m-d', 'pagado_el' => 'date:Y-m-d',
        'email_at' => 'datetime', 'tiene_respuesta' => 'bool',
        'subtotal' => 'float', 'base' => 'float', 'iva' => 'float', 'total' => 'float', 'trm' => 'float', 'total_moneda' => 'float',
    ];

    protected $appends = ['tipo_nombre'];

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }

    public function resolution()
    {
        return $this->belongsTo(Resolution::class);
    }

    public function referencia()
    {
        return $this->belongsTo(self::class, 'referencia_id');
    }

    public function notas()
    {
        return $this->hasMany(self::class, 'referencia_id');
    }

    public function getTipoNombreAttribute(): string
    {
        return Catalog::TIPOS[$this->tipo] ?? $this->tipo;
    }

    public function esNota(): bool
    {
        return in_array($this->tipo, ['91', '92', '95']);
    }

    public function esSoporte(): bool
    {
        return in_array($this->tipo, ['05', '95']);
    }

    public function dir(): string
    {
        $d = storage_path("app/dian/{$this->ambiente}");
        is_dir($d) || mkdir($d, 0755, true);

        return $d;
    }

    /** Nombre de archivo exigido por la DIAN: fv + NIT(10) + 000 + AA + consecutivo(8). */
    public function archivo(string $ext = 'xml', ?string $prefijo = null): string
    {
        $nit = str_pad(Company::get()->nit, 10, '0', STR_PAD_LEFT);

        return ($prefijo ?? Catalog::ARCHIVO[$this->tipo]).$nit.'000'.$this->created_at->format('y').str_pad($this->id, 8, '0', STR_PAD_LEFT).'.'.$ext;
    }

    public function xmlPath(): string
    {
        return $this->dir().'/'.$this->numero_completo.'.xml';
    }

    public function zipPath(): string
    {
        return $this->dir().'/'.$this->numero_completo.'.zip';
    }

    public function respuestaPath(): string
    {
        return $this->dir().'/'.$this->numero_completo.'-dian.xml';
    }

    public function adjuntoPath(): string
    {
        return $this->dir().'/'.$this->numero_completo.'-cliente.zip';
    }

    /** Normaliza líneas y calcula totales en COP. Con $trm > 1 los precios llegan en moneda extranjera y se convierten. */
    public static function totales(array $lineas, float $trm = 1.0): array
    {
        $ext = $trm !== 1.0;
        $out = ['lineas' => [], 'subtotal' => 0.0, 'base' => 0.0, 'iva' => 0.0, 'tarifas' => [], 'subtotal_moneda' => 0.0];
        foreach ($lineas as $l) {
            $cant = round((float) $l['cantidad'], 2);
            $precioM = round((float) $l['precio'], 2);
            $precio = $ext ? round($precioM * $trm, 2) : $precioM;
            $iva = isset($l['iva']) && $l['iva'] !== '' ? round((float) $l['iva'], 2) : null;
            $sub = round($cant * $precio, 2);
            $ivaValor = $iva === null ? 0.0 : round($sub * $iva / 100, 2);
            $out['lineas'][] = [
                'descripcion' => trim($l['descripcion']), 'codigo' => $l['codigo'] ?? null, 'unidad' => $l['unidad'] ?? '94',
                'cantidad' => $cant, 'precio' => $precio, 'iva' => $iva, 'subtotal' => $sub, 'iva_valor' => $ivaValor,
                'precio_moneda' => $ext ? $precioM : null, 'subtotal_moneda' => $ext ? round($cant * $precioM, 2) : null,
            ];
            $out['subtotal'] += $sub;
            $out['subtotal_moneda'] += $ext ? round($cant * $precioM, 2) : 0;
            if ($iva !== null) {
                $out['base'] += $sub;
                $out['iva'] += $ivaValor;
                $k = number_format($iva, 2, '.', '');
                $out['tarifas'][$k] = [
                    'base' => ($out['tarifas'][$k]['base'] ?? 0) + $sub,
                    'iva' => ($out['tarifas'][$k]['iva'] ?? 0) + $ivaValor,
                ];
            }
        }
        $out['subtotal'] = round($out['subtotal'], 2);
        $out['base'] = round($out['base'], 2);
        $out['iva'] = round($out['iva'], 2);
        $out['total'] = round($out['subtotal'] + $out['iva'], 2);
        $out['total_moneda'] = $ext ? round($out['subtotal_moneda'] + $out['iva'] / $trm, 2) : null;

        return $out;
    }
}
