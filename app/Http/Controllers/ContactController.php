<?php

namespace App\Http\Controllers;

use App\Dian\Catalog;
use App\Models\Contact;
use Illuminate\Http\Request;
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
        return Contact::validar($r->all(), $c);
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
