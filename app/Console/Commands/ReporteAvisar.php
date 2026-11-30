<?php

namespace App\Console\Commands;

use App\Reportes\Planilla;
use App\Reportes\Reporte;
use App\Telegram\Telegram;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/** El primer día hábil de cada mes manda por Telegram el reporte del mes que cerró: ingresos y planilla por pagar. */
class ReporteAvisar extends Command
{
    protected $signature = 'reportes:avisar {--mes= : Mes a enviar (Y-m); por defecto, el que acaba de cerrar} {--forzar : Enviar aunque no sea el primer día hábil o ya se haya enviado}';

    protected $description = 'Envía por Telegram el reporte mensual y los aportes de la planilla';

    public function handle(): int
    {
        $hoy = CarbonImmutable::today();
        $forzar = $this->option('forzar');
        if (! $forzar && ! $hoy->isSameDay(Planilla::diaHabil($hoy, 1))) {
            return self::SUCCESS;
        }
        $mes = $this->option('mes') ?: $hoy->subMonthNoOverflow()->format('Y-m');
        if (! in_array($mes, Reporte::meses(), true)) {
            $this->error("No hay reporte para $mes (empiezan en ".Reporte::DESDE.').');

            return self::FAILURE;
        }
        // Corre cada hora ese día: sale una sola vez, y si Telegram falla se reintenta en la siguiente
        if (! $forzar && ! Cache::add("reportes:aviso:$mes", true, now()->addDays(40))) {
            return self::SUCCESS;
        }
        $texto = self::texto($mes, Reporte::mes($mes));
        foreach (config('services.telegram.chats') as $chat) {
            if (! (Telegram::enviar($chat, $texto)['ok'] ?? false)) {
                Cache::forget("reportes:aviso:$mes");
                $this->error("Telegram no recibió el reporte de $mes.");

                return self::FAILURE;
            }
        }
        $this->info("Reporte de $mes enviado.");

        return self::SUCCESS;
    }

    private static function texto(string $mes, array $r): string
    {
        $peso = fn ($v) => '$'.number_format((float) $v, 0, ',', '.');
        $fecha = fn (string $f, string $formato) => CarbonImmutable::parse($f)->locale('es')->translatedFormat($formato);
        $i = $r['ingresos'];
        $p = $r['planilla'];
        $lineas = [
            '<b>Reporte de '.$fecha("$mes-01", 'F \d\e Y').'</b>',
            'Recibido en el mes: <b>'.$peso($i['total']).'</b>'.($i['total'] > 0 ? ' ('.round($i['exterior'] / $i['total'] * 100).' % del exterior)' : ''),
            '',
        ];
        if (isset($p['error'])) {
            $lineas[] = 'Planilla: '.Telegram::e($p['error']);
        } else {
            [$a, $b] = [$p['presuncion'], $p['sin_costos']];
            $lineas[] = '<b>Planilla de '.$fecha("{$p['periodo_pago']}-01", 'F').'</b> · paga a más tardar el <b>'.$fecha($p['vence'], 'l j \d\e F').'</b>';
            $lineas[] = 'Con presunción de costos: <b>'.$peso($a['total']).'</b> (salud '.$peso($a['salud']).' · pensión '.$peso($a['pension'])
                .($a['fsp'] ? ' · solidaridad '.$peso($a['fsp']) : '').')';
            $lineas[] = 'Sin restar costos: '.$peso($b['total']);
            $lineas[] = 'ARL opcional: '.$peso($a['arl']);
            if (! $a['obligado']) {
                $lineas[] = 'Con la presunción, el ingreso neto no llega a un salario mínimo: este mes no estás obligado a cotizar.';
            }
        }
        if (($pendientes = collect($r['por_cobrar']))->isNotEmpty()) {
            $lineas[] = '';
            $lineas[] = 'Por cobrar: <b>'.$peso($pendientes->sum('saldo')).'</b> en '.$pendientes->count().' factura(s): '
                .$pendientes->map(fn ($p) => $p['numero'].' '.Telegram::e($p['cliente']))->implode(', ');
        }
        if ($an = $r['anual']) {
            $lineas[] = '';
            $lineas[] = "Acumulado {$an['anio']}: ".$peso($an['total']).' · declarar renta desde '.$peso($an['tope_renta']).' · tope IVA '.$peso($an['tope_iva']);
        }
        $lineas[] = rtrim(config('app.url'), '/')."/reportes?mes=$mes";

        return implode("\n", $lineas);
    }
}
