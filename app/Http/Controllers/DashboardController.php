<?php

namespace App\Http\Controllers;

use App\Dian\Dian;
use App\Models\Document;
use App\Reportes\Reporte;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function __invoke()
    {
        $mes = fn () => Document::whereBetween('fecha', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()]);
        $reporte = Reporte::mes(now()->format('Y-m'));

        return Inertia::render('dashboard', [
            'kpis' => [
                // lo efectivamente recibido (lo que cuenta para la planilla) frente a lo facturado y lo pendiente
                'recibido_mes' => $reporte['ingresos']['total'],
                'facturado_mes' => (float) $mes()->where('ambiente', 'produccion')->where('tipo', '01')->where('estado', 'aceptado')->sum('total'),
                'por_cobrar' => round(collect($reporte['por_cobrar'])->sum('saldo'), 2),
                'por_cobrar_n' => count($reporte['por_cobrar']),
                'planilla_mes' => $reporte['planilla']['presuncion']['total'] ?? null,
                'documentos_mes' => $mes()->count(),
                'pendientes' => Document::whereIn('estado', ['firmado', 'enviado'])->count(),
                'rechazados' => Document::where('estado', 'rechazado')->count(),
            ],
            'recientes' => Document::with('contact:id,nombre')->orderByDesc('fecha')->orderByDesc('id')->limit(8)->get(),
            'checklist' => Dian::checklist(),
        ]);
    }
}
