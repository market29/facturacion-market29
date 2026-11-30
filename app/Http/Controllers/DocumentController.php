<?php

namespace App\Http\Controllers;

use App\Dian\Catalog;
use App\Dian\Documents;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Document;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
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
        $data = $r->validate(Documents::reglas(), Documents::MENSAJES);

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
        if (in_array($document->estado, ['aceptado', 'enviado']) || $document->origen === 'xubio') {
            return back()->with('error', 'Un documento aceptado, en validación o importado no se puede regenerar.');
        }
        try {
            Documents::firmar($document);
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('ok', 'XML regenerado y firmado.');
    }

    /** pagado_el = fecha en que se recibió el pago; vacío = por cobrar. */
    public function pago(Request $r, Document $document)
    {
        try {
            Documents::registrarPago($document, $r->input('pagado_el') ?: null);
        } catch (\RuntimeException|ValidationException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('ok', $document->pagado_el ? "Pago de {$document->numero_completo} registrado el {$document->pagado_el->toDateString()}." : "{$document->numero_completo} quedó por cobrar.");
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
        try {
            Documents::eliminar($document);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return to_route('documentos.index')->with('ok', 'Documento eliminado.');
    }
}
