<?php

namespace App\Models;

use App\Dian\Catalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class Contact extends Model
{
    protected $guarded = [];

    /** Valida y normaliza los datos de un contacto (panel web y bot). Lanza ValidationException. */
    public static function validar(array $datos, ?self $ignorar = null): array
    {
        $d = Validator::make($datos, [
            'tipo_documento' => ['required', Rule::in(array_keys(Catalog::IDENTIFICACION))],
            'numero' => ['required', 'string', 'max:20', Rule::unique('contacts')->where('tipo_documento', $datos['tipo_documento'] ?? null)->ignore($ignorar)],
            'nombre' => 'required|string|max:200',
            'tipo_persona' => 'required|in:1,2',
            'regimen' => 'required|in:48,49',
            'responsabilidades' => 'nullable|string|max:100',
            'direccion' => 'nullable|string|max:200',
            'pais' => ['required', Rule::in(array_keys(Catalog::PAISES))],
            'municipio' => ['required_if:pais,CO', 'nullable', Rule::in(array_keys(Catalog::municipios()))],
            'ciudad' => 'nullable|string|max:100',
            'telefono' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:150',
        ])->validate();
        $d['numero'] = preg_replace('/[^0-9A-Za-z]/', '', $d['numero']);
        $d['dv'] = $d['tipo_documento'] === '31' ? Catalog::dv($d['numero']) : null;
        $d['responsabilidades'] = ($d['responsabilidades'] ?? null) ?: 'R-99-PN';
        if ($d['pais'] !== 'CO') {
            $d['municipio'] = null;
        }

        return $d;
    }

    public function documents()
    {
        return $this->hasMany(Document::class);
    }
}
