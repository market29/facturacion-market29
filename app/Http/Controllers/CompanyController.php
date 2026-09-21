<?php

namespace App\Http\Controllers;

use App\Dian\Catalog;
use App\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class CompanyController extends Controller
{
    public function edit()
    {
        return Inertia::render('configuracion/empresa', [
            'empresa' => Company::get(),
            'catalogo' => ['regimen' => Catalog::REGIMEN, 'responsabilidades' => Catalog::RESPONSABILIDADES, 'municipios' => Catalog::lista()],
        ]);
    }

    public function update(Request $r)
    {
        $d = $r->validate([
            'tipo_persona' => 'required|in:1,2',
            'nit' => 'required|string|max:20',
            'razon_social' => 'required|string|max:200',
            'nombre_comercial' => 'nullable|string|max:200',
            'regimen' => 'required|in:48,49',
            'responsabilidades' => 'required|array|min:1',
            'direccion' => 'required|string|max:200',
            'municipio' => ['required', Rule::in(array_keys(Catalog::municipios()))],
            'telefono' => 'nullable|string|max:30',
            'email' => 'required|email|max:150',
            'ciiu' => 'nullable|string|max:10',
            'matricula' => 'nullable|string|max:30',
        ]);
        $d['nit'] = preg_replace('/\D/', '', $d['nit']);
        $d['dv'] = Catalog::dv($d['nit']);
        $d['tipo_documento'] = '31';
        $d['tributo'] = $d['regimen'] === '48' ? '01' : 'ZZ';
        $d['responsabilidades'] = implode(';', $d['responsabilidades']);
        Company::get()->update($d);

        return back()->with('ok', 'Datos de la empresa guardados.');
    }
}
