<?php

namespace App\Http\Controllers;

use App\Dian\Dian;
use App\Models\Document;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function __invoke()
    {
        $mes = fn () => Document::whereBetween('fecha', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()]);

        return Inertia::render('dashboard', [
            'kpis' => [
                // solo dinero real: producción y aceptado (incluye el histórico de Xubio)
                'facturado_mes' => (float) $mes()->where('ambiente', 'produccion')->where('tipo', '01')->where('estado', 'aceptado')->sum('total'),
                'documentos_mes' => $mes()->count(),
                'pendientes' => Document::whereIn('estado', ['firmado', 'enviado'])->count(),
                'rechazados' => Document::where('estado', 'rechazado')->count(),
            ],
            'recientes' => Document::with('contact:id,nombre')->orderByDesc('fecha')->orderByDesc('id')->limit(8)->get(),
            'checklist' => Dian::checklist(),
        ]);
    }
}
