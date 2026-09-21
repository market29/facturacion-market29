<?php

namespace App\Http\Controllers;

use App\Dian\Catalog;
use App\Dian\Dian;
use App\Dian\Documents;
use App\Models\Document;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class DianController extends Controller
{
    public function index()
    {
        $resumen = Document::where('ambiente', 'habilitacion')
            ->selectRaw('tipo, estado, count(*) as n')->groupBy('tipo', 'estado')->get()
            ->groupBy('tipo')->map(fn ($g) => $g->pluck('n', 'estado'));

        return Inertia::render('configuracion/dian', [
            'checklist' => Dian::checklist(),
            'ambiente' => Dian::ambiente(),
            'wsdl' => Dian::wsdl(),
            'tipos' => Catalog::TIPOS,
            'resumen' => $resumen,
            'pendientes' => Document::where('estado', 'enviado')->whereNotNull('track_id')->count(),
            'ultimos' => Document::with('contact:id,nombre')->where('ambiente', 'habilitacion')->latest('id')->limit(10)->get(),
        ]);
    }

    /** Genera y envía UN documento de prueba (la UI lo llama en bucle). */
    public function prueba(Request $r)
    {
        $r->validate(['tipo' => ['required', Rule::in(array_keys(Catalog::TIPOS))]]);
        try {
            $doc = Documents::prueba($r->tipo);
            $res = Documents::enviar($doc);
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
        $doc->refresh();

        return response()->json([
            'id' => $doc->id, 'documento' => $doc->numero_completo, 'estado' => $doc->estado,
            'mensaje' => $res['mensaje'], 'errores' => $res['errores'], 'track_id' => $doc->track_id,
        ]);
    }

    /** Consulta el estado de todos los envíos pendientes. */
    public function estados()
    {
        $n = 0;
        $errores = [];
        foreach (Document::where('estado', 'enviado')->whereNotNull('track_id')->limit(60)->get() as $doc) {
            try {
                Documents::actualizar($doc);
                $n++;
            } catch (\Throwable $e) {
                $errores[] = "{$doc->numero_completo}: {$e->getMessage()}";
            }
        }

        return back()->with($errores ? 'error' : 'ok', "$n documento(s) consultados.".($errores ? ' '.implode(' | ', $errores) : ''));
    }
}
