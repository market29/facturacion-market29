<?php

namespace App\Http\Controllers;

use App\Dian\Catalog;
use App\Dian\Documents;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Document;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class DocumentController extends Controller
{
    public function index(Request $r)
    {
        $q = Document::with('contact:id,nombre,numero')->orderByDesc('fecha')->orderByDesc('id');
        $r->tipo && $q->where('tipo', $r->tipo);
        $r->estado && $q->where('estado', $r->estado);
        $r->q && $q->where(fn ($w) => $w->where('numero_completo', 'like', "%{$r->q}%")->orWhereHas('contact', fn ($c) => $c->where('nombre', 'like', "%{$r->q}%")));

        return Inertia::render('documentos/index', [
            'documentos' => $q->paginate(25)->withQueryString(),
            'filtros' => $r->only('tipo', 'estado', 'q'),
            'tipos' => Catalog::TIPOS,
        ]);
    }

    public function create(Request $r)
    {
        $tipo = $r->get('tipo', '01');
        $ref = $r->referencia ? Document::with('contact')->findOrFail($r->referencia) : null;

        return Inertia::render('documentos/form', [
            'tipo' => $tipo,
            'referencia' => $ref,
            'contactos' => Contact::orderBy('nombre')->get(['id', 'nombre', 'numero', 'email']),
            'productos' => Product::orderBy('nombre')->get(),
            'catalogo' => ['medios_pago' => Catalog::MEDIOS_PAGO, 'unidades' => Catalog::UNIDADES, 'conceptos' => Catalog::CONCEPTOS[$tipo] ?? [], 'tipos' => Catalog::TIPOS, 'monedas' => Catalog::MONEDAS],
            'iva_defecto' => Company::get()->regimen === '48' ? 19 : null,
        ]);
    }

    public function store(Request $r)
    {
        $data = $r->validate([
            'tipo' => 'required|in:01,91,92,05,95',
            'contact_id' => 'required|exists:contacts,id',
            'forma_pago' => 'required|in:1,2',
            'medio_pago' => 'required|string|max:3',
            'moneda' => ['required', Rule::in(array_keys(Catalog::MONEDAS))],
            'trm' => 'required_unless:moneda,COP|nullable|numeric|min:0.0001',
            'vencimiento' => 'nullable|date',
            'nota' => 'nullable|string|max:5000',
            'referencia_id' => 'required_if:tipo,91,92,95|nullable|exists:documents,id',
            'concepto' => 'required_if:tipo,91,92,95|nullable|string|max:1',
            'lineas' => 'required|array|min:1',
            'lineas.*.descripcion' => 'required|string|max:300',
            'lineas.*.cantidad' => 'required|numeric|min:0.01',
            'lineas.*.precio' => 'required|numeric|min:0',
            'lineas.*.iva' => 'nullable|numeric|in:0,5,19',
            'lineas.*.unidad' => 'nullable|string|max:4',
            'lineas.*.codigo' => 'nullable|string|max:50',
        ]);

        try {
            $doc = Documents::crear($data);
        } catch (\Throwable $e) {
            return back()->withErrors(['general' => $e->getMessage()])->withInput();
        }

        return to_route('documentos.show', $doc)->with('ok', "{$doc->tipo_nombre} {$doc->numero_completo} generada y firmada.");
    }

    public function show(Document $document)
    {
        $document->load('contact', 'referencia:id,numero_completo,tipo,cufe', 'notas:id,numero_completo,tipo,estado,total,referencia_id', 'resolution');

        return Inertia::render('documentos/show', [
            'documento' => $document,
            'catalogo' => ['medios_pago' => Catalog::MEDIOS_PAGO, 'unidades' => Catalog::UNIDADES, 'conceptos' => Catalog::CONCEPTOS[$document->tipo] ?? [], 'tipos' => Catalog::TIPOS],
        ]);
    }

    public function enviar(Document $document)
    {
        try {
            $r = Documents::enviar($document);
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
        $document->refresh();
        $msg = $r['mensaje'] ?: ($r['track_id'] ? "Recibido por la DIAN (track {$r['track_id']}). Consulta el estado en unos segundos." : 'Enviado.');

        return back()->with($document->estado === 'rechazado' ? 'error' : 'ok', 'DIAN: '.$msg);
    }

    public function actualizar(Document $document)
    {
        try {
            $r = Documents::actualizar($document);
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
        $document->refresh();

        return back()->with($document->estado === 'rechazado' ? 'error' : 'ok', 'DIAN: '.($r['mensaje'] ?: ($r['pendiente'] ? 'Aún en proceso, intenta de nuevo.' : 'Actualizado.')));
    }

    /** Regenera y firma el XML (tras corregir datos de empresa/contacto) sin cambiar el número. */
    public function refirmar(Document $document)
    {
        if ($document->estado === 'aceptado' || $document->origen === 'xubio') {
            return back()->with('error', 'Un documento aceptado o importado no se puede regenerar.');
        }
        try {
            Documents::firmar($document);
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('ok', 'XML regenerado y firmado.');
    }

    public function pdf(Document $document)
    {
        return response(Documents::pdf($document), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$document->numero_completo.'.pdf"',
        ]);
    }

    public function xml(Document $document)
    {
        return response()->download($document->xmlPath(), $document->numero_completo.'.xml');
    }

    public function email(Document $document)
    {
        try {
            Documents::email($document);
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('ok', 'Correo enviado a '.$document->contact->email);
    }

    public function destroy(Document $document)
    {
        if (! in_array($document->estado, ['firmado', 'rechazado']) || $document->origen === 'xubio') {
            return back()->with('error', 'Solo se pueden eliminar documentos que la DIAN no ha aceptado.');
        }
        if ($document->notas()->exists()) {
            return back()->with('error', 'Tiene notas asociadas.');
        }
        DB::transaction(function () use ($document) {
            $res = $document->resolution;
            if ($res && $res->consecutivo - 1 == $document->numero) {
                $res->decrement('consecutivo'); // libera el número si era el último emitido
            }
            foreach ([$document->xmlPath(), $document->zipPath(), $document->respuestaPath(), $document->adjuntoPath()] as $f) {
                is_file($f) && unlink($f);
            }
            $document->delete();
        });

        return to_route('documentos.index')->with('ok', 'Documento eliminado.');
    }
}
