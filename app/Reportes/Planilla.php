<?php

namespace App\Reportes;

use Carbon\CarbonImmutable;
use RuntimeException;

/**
 * Aportes a seguridad social del independiente por cuenta propia: planilla PILA mes vencido sobre lo percibido en el mes.
 * Ley 2277/2022 art. 89 · Decreto 780/2016 arts. 3.2.7.x (Decretos 1601/2022 y 379/2026) · Resolución UGPP 532/2024.
 */
class Planilla
{
    /** SMMLV por año: Decreto 1469/2025 (2026). */
    const SMMLV = [2025 => 1423500, 2026 => 1750905];

    /** Presunción de costos de la UGPP (Res. 532/2024, vigente desde mayo de 2026): sección J, que incluye el CIIU 6201. */
    const COSTOS_PRESUNTOS = 0.6117;

    const SALUD = 0.125;

    const PENSION = 0.16;

    const ARL_RIESGO_I = 0.00522;

    // ponytail: tarifas fijas; la reforma pensional (Ley 2381/2024, C-264/2026) rige desde abril de 2027 y puede cambiarlas
    const TARIFAS_HASTA = '2027-03';

    /** Día hábil de pago según los dos últimos dígitos del documento (hasta → día). Decreto 780/2016 art. 3.2.2.1. */
    const DIA_HABIL = [7 => 2, 14 => 3, 21 => 4, 28 => 5, 35 => 6, 42 => 7, 49 => 8, 56 => 9, 63 => 10, 69 => 11, 75 => 12, 81 => 13, 87 => 14, 93 => 15, 99 => 16];

    /** IBC y aportes del periodo (Y-m) para un ingreso bruto percibido, restando o no la presunción de costos. */
    public static function calcular(float $bruto, string $periodo, bool $presuncion): array
    {
        if ($periodo > self::TARIFAS_HASTA) {
            throw new RuntimeException('Desde abril de 2027 rige la reforma pensional: hay que revisar las tarifas de App\Reportes\Planilla.');
        }
        $sm = self::SMMLV[(int) substr($periodo, 0, 4)] ?? throw new RuntimeException('Falta el salario mínimo de '.substr($periodo, 0, 4).' en App\Reportes\Planilla::SMMLV.');
        $costos = $presuncion ? round($bruto * self::COSTOS_PRESUNTOS, 2) : 0.0;
        $neto = $bruto - $costos;
        // IBC al peso superior y aportes al múltiplo de 100 superior (Decreto 780/2016 art. 3.2.1.5); round() quita el ruido binario
        $ibc = (int) min(25 * $sm, max($sm, ceil(round(0.4 * $neto, 2))));
        $aporte = fn (float $tasa) => (int) (ceil(round($ibc * $tasa, 2) / 100) * 100);
        $tasaFsp = self::fsp($ibc / $sm);
        $salud = $aporte(self::SALUD);
        $pension = $aporte(self::PENSION);
        $fsp = $tasaFsp ? $aporte($tasaFsp) : 0;

        return [
            'costos' => $costos, 'neto' => $neto,
            'obligado' => $neto >= $sm, // por debajo de 1 SMMLV neto no hay obligación; si cotiza, el IBC mínimo es 1 SMMLV
            'ibc' => $ibc, 'salud' => $salud, 'pension' => $pension, 'fsp' => $fsp, 'fsp_tasa' => $tasaFsp,
            'total' => $salud + $pension + $fsp,
            'arl' => $aporte(self::ARL_RIESGO_I), 'caja_2' => $aporte(0.02), 'caja_06' => $aporte(0.006), // voluntarios
        ];
    }

    /** Fondo de Solidaridad Pensional según el IBC en salarios mínimos (Ley 797/2003 arts. 7 y 8). */
    private static function fsp(float $veces): float
    {
        return match (true) {
            $veces < 4 => 0.0,
            $veces < 16 => 0.01,
            $veces < 17 => 0.012,
            $veces < 18 => 0.014,
            $veces < 19 => 0.016,
            $veces <= 20 => 0.018,
            default => 0.02,
        };
    }

    /** Último día para pagar la planilla del periodo (se paga el mes siguiente: mes vencido). */
    public static function vencimiento(string $periodo, string $documento): CarbonImmutable
    {
        $digitos = (int) substr($documento, -2);

        return self::diaHabil(CarbonImmutable::parse("$periodo-01")->addMonth(), collect(self::DIA_HABIL)->first(fn ($n, $hasta) => $digitos <= $hasta));
    }

    /** El n-ésimo día hábil (lunes a viernes, sin festivos) del mes de $d. */
    public static function diaHabil(CarbonImmutable $d, int $n): CarbonImmutable
    {
        $festivos = self::festivos($d->year);
        for ($d = $d->startOfMonth(), $habiles = 0; ; $d = $d->addDay()) {
            if ($d->isWeekday() && ! in_array($d->toDateString(), $festivos, true) && ++$habiles === $n) {
                return $d;
            }
        }
    }

    /** Festivos de Colombia; los trasladables pasan al lunes siguiente (Ley 51/1983). */
    public static function festivos(int $y): array
    {
        $pascua = CarbonImmutable::create($y, 3, 21)->addDays(easter_days($y));
        $lunes = fn (CarbonImmutable $d) => $d->isMonday() ? $d : $d->next(CarbonImmutable::MONDAY);
        $trasladables = array_map(fn ($md) => CarbonImmutable::parse("$y-$md"), ['01-06', '03-19', '06-29', '08-15', '10-12', '11-01', '11-11']);
        $moviles = [
            $pascua->subDays(3), $pascua->subDays(2), // Jueves y Viernes Santo
            ...array_map($lunes, [...$trasladables, $pascua->addDays(39), $pascua->addDays(60), $pascua->addDays(68)]), // Ascensión, Corpus, Sagrado Corazón
        ];

        return [...["$y-01-01", "$y-05-01", "$y-07-20", "$y-08-07", "$y-12-08", "$y-12-25"], ...array_map(fn ($d) => $d->toDateString(), $moviles)];
    }
}
