<?php

namespace App\Http\Controllers;

use App\Dian\Catalog;
use App\Dian\Dian;
use App\Models\Resolution;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ResolutionController extends Controller
{
    public function index()
    {
        return Inertia::render('configuracion/resoluciones', [
            'resoluciones' => Resolution::withCount('documents')->orderBy('ambiente')->orderBy('tipo')->get(),
            'tipos' => Catalog::TIPOS,
            'ambiente' => Dian::ambiente(),
            'rangos' => session('rangos'),
        ]);
    }

    private function datos(Request $r, ?Resolution $res = null): array
    {
        $d = $r->validate([
            'tipo' => ['required', Rule::in(array_keys(Catalog::TIPOS))],
            'ambiente' => 'required|in:habilitacion,produccion',
            'numero' => 'nullable|string|max:30',
            'prefijo' => 'required|alpha_num:ascii|max:4',
            'desde' => 'required|integer|min:1',
            'hasta' => 'required|integer|gte:desde',
            'fecha_desde' => 'nullable|date',
            'fecha_hasta' => 'nullable|date|after_or_equal:fecha_desde',
            'clave_tecnica' => 'nullable|string|max:100',
            'consecutivo' => 'required|integer|gte:desde',
        ]);
        $r->validate(['tipo' => Rule::unique('resolutions')->where('ambiente', $d['ambiente'])->ignore($res)], ['tipo.unique' => 'Ya existe una resolución para ese tipo en ese ambiente.']);
        $d['prefijo'] = strtoupper($d['prefijo']);

        return $d;
    }

    public function store(Request $r)
    {
        Resolution::create($this->datos($r));

        return back()->with('ok', 'Resolución guardada.');
    }

    public function update(Request $r, Resolution $resolution)
    {
        $resolution->update($this->datos($r, $resolution));

        return back()->with('ok', 'Resolución actualizada.');
    }

    public function destroy(Resolution $resolution)
    {
        if ($resolution->documents()->exists()) {
            return back()->with('error', 'Tiene documentos emitidos; no se puede eliminar.');
        }
        $resolution->delete();

        return back()->with('ok', 'Resolución eliminada.');
    }

    /** Consulta a la DIAN los rangos asociados al software (GetNumberingRange). */
    public function dian()
    {
        try {
            $rangos = Dian::rangos();
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('rangos', $rangos)->with('ok', count($rangos).' rango(s) recibidos de la DIAN.');
    }
}
