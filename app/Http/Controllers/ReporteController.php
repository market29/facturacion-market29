<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Document;
use App\Reportes\Planilla;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Reporte mensual: ingresos del mes, aportes de la planilla (mes vencido) y acumulado del año frente a los topes. */
class ReporteController extends Controller
{
    const DESDE = '2026-10'; // primer mes con reporte

    /** UVT por año (Res. DIAN 000238/2025 para 2026). */
    const UVT = [2026 => 52374];

    public function __invoke(Request $r)
    {
        $meses = [];
        for ($m = CarbonImmutable::parse(self::DESDE.'-01'); $m->lte(now()); $m = $m->addMonth()) {
            $meses[] = $m->format('Y-m');
        }
        $cerrados = array_values(array_filter($meses, fn ($m) => CarbonImmutable::parse("$m-01")->endOfMonth()->isPast()));
        $mes = in_array($r->query('mes'), $meses, true) ? $r->query('mes') : (end($cerrados) ?: end($meses)); // por defecto el último mes cerrado
        $ini = CarbonImmutable::parse("$mes-01");

        $docs = self::ingresos($ini, $ini->endOfMonth())->load('contact:id,nombre,pais');
        $total = self::suma($docs);
        $exterior = self::suma($docs->filter(fn ($d) => $d->contact->pais !== 'CO'));

        try {
            $planilla = [
                'presuncion' => Planilla::calcular($total, $mes, true),
                'sin_costos' => Planilla::calcular($total, $mes, false),
                'smmlv' => Planilla::SMMLV[$ini->year],
                'periodo_pago' => $ini->addMonth()->format('Y-m'),
                'vence' => Planilla::vencimiento($mes, Company::get()->nit)->toDateString(),
            ];
        } catch (\RuntimeException $e) {
            $planilla = ['error' => $e->getMessage()];
        }

        return Inertia::render('reportes/index', [
            'meses' => $meses, 'mes' => $mes, 'cerrado' => in_array($mes, $cerrados, true),
            'ingresos' => [
                'total' => $total, 'exterior' => $exterior, 'colombia' => $total - $exterior, 'credito' => $docs->where('forma_pago', '2')->count(),
                'por_moneda' => $docs->where('moneda', '!=', 'COP')->groupBy('moneda')->map(fn ($g) => self::suma($g, 'total_moneda')),
            ],
            'documentos' => $docs->values(),
            'planilla' => $planilla,
            'anual' => rescue(fn () => self::anual($ini), null, false),
        ]);
    }

    /** Facturas y notas aceptadas en producción (incluye el histórico de Xubio). */
    private static function ingresos(CarbonImmutable $desde, CarbonImmutable $hasta)
    {
        return Document::where('ambiente', 'produccion')->where('estado', 'aceptado')->whereIn('tipo', ['01', '91', '92'])
            ->whereBetween('fecha', [$desde->toDateString(), $hasta->toDateString()])->orderBy('fecha')->orderBy('id')->get();
    }

    /** Facturas y notas débito suman; notas crédito restan. */
    private static function suma($docs, string $campo = 'total'): float
    {
        return round($docs->sum(fn ($d) => ($d->tipo === '91' ? -1 : 1) * (float) $d->{$campo}), 2);
    }

    /** Enero → mes elegido: topes de no responsable de IVA (art. 437) y de declarar renta, y renta exenta del 25 % (art. 206 num. 10). */
    private static function anual(CarbonImmutable $ini): ?array
    {
        $uvt = self::UVT[$ini->year] ?? null;
        if (! $uvt) {
            return null;
        }
        $docs = self::ingresos($ini->startOfYear(), $ini->endOfMonth())->load('contact:id,pais');
        $total = self::suma($docs);
        // Aportes de salud y pensión no son renta (arts. 55 y 56 ET): solo los que calcula este reporte, desde DESDE
        $aportes = 0;
        for ($m = CarbonImmutable::parse(max(self::DESDE, $ini->format('Y').'-01').'-01'); $m->lte($ini); $m = $m->addMonth()) {
            $c = Planilla::calcular(self::suma($docs->filter(fn ($d) => $d->fecha->format('Y-m') === $m->format('Y-m'))), $m->format('Y-m'), true);
            $aportes += $c['obligado'] ? $c['salud'] + $c['pension'] : 0;
        }

        return [
            'anio' => $ini->year, 'uvt' => $uvt, 'total' => $total,
            'exterior' => self::suma($docs->filter(fn ($d) => $d->contact->pais !== 'CO')),
            'tope_iva' => 3500 * $uvt, 'tope_renta' => 1400 * $uvt,
            'aportes' => $aportes,
            'exenta_25' => (int) min(round(0.25 * max(0, $total - $aportes)), 790 * $uvt),
            'exenta_tope' => 790 * $uvt,
        ];
    }
}
