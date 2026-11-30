<?php

namespace App\Reportes;

use App\Models\Company;
use App\Models\Document;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Reporte mensual (panel y aviso de Telegram): ingresos del mes, planilla mes vencido y acumulado del año frente a los topes. */
class Reporte
{
    const DESDE = '2026-10'; // primer mes con reporte

    /** UVT por año (Res. DIAN 000238/2025 para 2026). */
    const UVT = [2026 => 52374];

    /** Meses con reporte, de DESDE al actual (Y-m). */
    public static function meses(): array
    {
        $meses = [];
        for ($m = CarbonImmutable::parse(self::DESDE.'-01'); $m->lte(now()); $m = $m->addMonth()) {
            $meses[] = $m->format('Y-m');
        }

        return $meses;
    }

    public static function cerrado(string $mes): bool
    {
        return CarbonImmutable::parse("$mes-01")->endOfMonth()->isPast();
    }

    /** El último mes cerrado (o el actual si aún no hay ninguno). */
    public static function ultimoCerrado(): string
    {
        $cerrados = array_filter(self::meses(), self::cerrado(...));

        return end($cerrados) ?: self::DESDE;
    }

    public static function mes(string $mes): array
    {
        $ini = CarbonImmutable::parse("$mes-01");
        $docs = self::recibido($ini, $ini->endOfMonth());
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

        return [
            'ingresos' => [
                'total' => $total, 'exterior' => $exterior, 'colombia' => $total - $exterior,
                'por_moneda' => $docs->where('moneda', '!=', 'COP')->groupBy('moneda')->map(fn ($g) => self::suma($g, 'recibido_moneda')),
            ],
            'documentos' => $docs,
            'planilla' => $planilla,
            'anual' => rescue(fn () => self::anual($ini), null, false),
            'por_cobrar' => self::porCobrar()->map(fn ($d) => [
                'id' => $d->id, 'numero' => $d->numero_completo, 'fecha' => $d->fecha->toDateString(), 'vencimiento' => $d->vencimiento?->toDateString(),
                'cliente' => $d->contact->nombre, 'saldo' => $d->saldo, 'moneda' => $d->moneda, 'total_moneda' => $d->total_moneda,
            ]),
        ];
    }

    private static function aceptados()
    {
        return Document::where('ambiente', 'produccion')->where('estado', 'aceptado'); // incluye el histórico de Xubio
    }

    /**
     * Lo efectivamente recibido entre dos fechas: cada factura (o nota débito) en su fecha de pago, por lo que quedó tras
     * las notas crédito previas al pago; una nota crédito posterior al pago es una devolución y resta en su fecha.
     * Cada documento trae `recibido` (COP) y `recibido_moneda`.
     */
    private static function recibido(CarbonImmutable $desde, CarbonImmutable $hasta): Collection
    {
        $rango = [$desde->toDateString(), $hasta->toDateString()];
        $credito = fn (Document $n) => $n->tipo === '91' && $n->estado === 'aceptado';
        $facturas = self::aceptados()->whereIn('tipo', ['01', '92'])->whereBetween('pagado_el', $rango)->with(['notas', 'contact:id,nombre,pais'])->get()
            ->each(function (Document $f) use ($credito) {
                $previas = $f->notas->filter(fn ($n) => $credito($n) && $n->fecha->lte($f->pagado_el));
                $f->recibido = round($f->total - $previas->sum('total'), 2);
                $f->recibido_moneda = $f->total_moneda === null ? null : round($f->total_moneda - $previas->sum('total_moneda'), 2);
                $f->unsetRelation('notas');
            });
        $devoluciones = self::aceptados()->where('tipo', '91')->whereBetween('fecha', $rango)->with(['referencia', 'contact:id,nombre,pais'])->get()
            ->filter(fn ($n) => $n->referencia?->pagado_el && $n->referencia->pagado_el->lte($n->fecha))
            ->each(function (Document $n) {
                $n->recibido = -$n->total;
                $n->recibido_moneda = $n->total_moneda === null ? null : -$n->total_moneda;
                $n->unsetRelation('referencia');
            });

        return $facturas->concat($devoluciones)->sortBy(fn ($d) => (($d->tipo === '91' ? $d->fecha : $d->pagado_el)->toDateString()).str_pad($d->id, 10, '0', STR_PAD_LEFT))->values();
    }

    /** Facturas y notas débito aceptadas sin pago registrado, con su saldo tras las notas crédito (las anuladas no salen). */
    public static function porCobrar(): Collection
    {
        return self::aceptados()->whereIn('tipo', ['01', '92'])->whereNull('pagado_el')->with(['notas', 'contact:id,nombre,alias'])->orderBy('fecha')->get()
            ->each(fn (Document $d) => $d->saldo = round($d->total - $d->notas->where('tipo', '91')->where('estado', 'aceptado')->sum('total'), 2))
            ->filter(fn (Document $d) => $d->saldo > 0.01)->values();
    }

    private static function suma($docs, string $campo = 'recibido'): float
    {
        return round($docs->sum(fn ($d) => (float) $d->{$campo}), 2);
    }

    /** Enero → mes elegido: topes de no responsable de IVA (art. 437) y de declarar renta, y renta exenta del 25 % (art. 206 num. 10). */
    private static function anual(CarbonImmutable $ini): ?array
    {
        $uvt = self::UVT[$ini->year] ?? null;
        if (! $uvt) {
            return null;
        }
        $docs = self::recibido($ini->startOfYear(), $ini->endOfMonth());
        $total = self::suma($docs);
        // Aportes de salud y pensión no son renta (arts. 55 y 56 ET): solo los que calcula este reporte, desde DESDE
        $aportes = 0;
        for ($m = CarbonImmutable::parse(max(self::DESDE, $ini->format('Y').'-01').'-01'); $m->lte($ini); $m = $m->addMonth()) {
            $delMes = $docs->filter(fn ($d) => ($d->tipo === '91' ? $d->fecha : $d->pagado_el)->format('Y-m') === $m->format('Y-m'));
            $c = Planilla::calcular(self::suma($delMes), $m->format('Y-m'), true);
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
