<?php

namespace App\Http\Controllers;

use App\Dian\Catalog;
use App\Models\Contact;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ContactController extends Controller
{
    public function index()
    {
        return Inertia::render('contactos/index', [
            'contactos' => Contact::withCount('documents')->orderBy('nombre')->get(),
            'catalogo' => [
                'identificacion' => Catalog::IDENTIFICACION, 'regimen' => Catalog::REGIMEN,
                'responsabilidades' => Catalog::RESPONSABILIDADES, 'municipios' => Catalog::lista(), 'paises' => Catalog::PAISES,
            ],
        ]);
    }

    private function datos(Request $r, ?Contact $c = null): array
    {
        $d = $r->validate([
            'tipo_documento' => ['required', Rule::in(array_keys(Catalog::IDENTIFICACION))],
            'numero' => ['required', 'string', 'max:20', Rule::unique('contacts')->where('tipo_documento', $r->tipo_documento)->ignore($c)],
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
        ]);
        $d['numero'] = preg_replace('/\D/', '', $d['numero']);
        $d['dv'] = $d['tipo_documento'] === '31' ? Catalog::dv($d['numero']) : null;
        $d['responsabilidades'] = $d['responsabilidades'] ?: 'R-99-PN';
        if ($d['pais'] !== 'CO') {
            $d['municipio'] = null;
        }

        return $d;
    }

    public function store(Request $r)
    {
        Contact::create($this->datos($r));

        return back()->with('ok', 'Contacto creado.');
    }

    public function update(Request $r, Contact $contact)
    {
        $contact->update($this->datos($r, $contact));

        return back()->with('ok', 'Contacto actualizado.');
    }

    public function destroy(Contact $contact)
    {
        if ($contact->documents()->exists()) {
            return back()->with('error', 'Tiene documentos emitidos; no se puede eliminar.');
        }
        $contact->delete();

        return back()->with('ok', 'Contacto eliminado.');
    }
}
