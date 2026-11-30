<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Contact;
use App\Models\Document;
use App\Models\User;
use App\Reportes\Planilla;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\TestCase;

/** Reporte mensual y planilla PILA del independiente por cuenta propia (valores de control verificados a mano). */
class ReportesTest extends TestCase
{
    use RefreshDatabase;

    public function test_aportes_con_y_sin_presuncion_de_costos_minimo_maximo_y_solidaridad(): void
    {
        $c = fn (float $bruto, bool $presuncion) => Planilla::calcular($bruto, '2026-10', $presuncion);
        $ver = fn (array $r) => [$r['ibc'], $r['salud'], $r['pension'], $r['fsp'], $r['arl']];

        $this->assertSame([1750905, 218900, 280200, 0, 9200], $ver($c(5_000_000, true))); // 40 % del neto < 1 SMMLV → IBC mínimo
        $this->assertSame([3106400, 388300, 497100, 0, 16300], $ver($c(20_000_000, true)));
        $this->assertSame([8000000, 1000000, 1280000, 80000, 41800], $ver($c(20_000_000, false))); // ≥ 4 SMMLV → 1 % solidaridad
        $this->assertSame([9319200, 1164900, 1491100, 93200, 48700], $ver($c(60_000_000, true)));
        $this->assertSame(1164900 + 1491100 + 93200, $c(60_000_000, true)['total']); // ARL y caja no suman: son voluntarias

        $max = $c(500_000_000, false);
        $this->assertSame([25 * 1750905, 0.02], [$max['ibc'], $max['fsp_tasa']]);

        $bajo = $c(4_000_000, true); // neto 1.553.200 < 1 SMMLV: no obligado
        $this->assertSame([false, 1750905], [$bajo['obligado'], $bajo['ibc']]);
        $this->assertTrue($c(4_000_000, false)['obligado']);
    }

    public function test_sin_salario_minimo_del_anio_o_con_la_reforma_pensional_no_calcula_a_ciegas(): void
    {
        foreach (['2027-01' => 'salario mínimo', '2027-04' => 'reforma pensional'] as $periodo => $motivo) {
            try {
                Planilla::calcular(1, $periodo, true);
                $this->fail($periodo);
            } catch (RuntimeException $e) {
                $this->assertStringContainsString($motivo, $e->getMessage());
            }
        }
    }

    public function test_vencimiento_mes_vencido_por_ultimos_digitos_y_festivos(): void
    {
        $this->assertSame([
            '2026-01-01', '2026-01-12', '2026-03-23', '2026-04-02', '2026-04-03', '2026-05-01', '2026-05-18', '2026-06-08', '2026-06-15',
            '2026-06-29', '2026-07-20', '2026-08-07', '2026-08-17', '2026-10-12', '2026-11-02', '2026-11-16', '2026-12-08', '2026-12-25',
        ], collect(Planilla::festivos(2026))->sort()->values()->all());

        $this->assertSame('2026-11-17', Planilla::vencimiento('2026-10', '1098675163')->toDateString()); // 63 → 10.º hábil
        $this->assertSame('2026-11-04', Planilla::vencimiento('2026-10', '1000000000')->toDateString()); // 00 → 2.º hábil (el 2 es festivo)
        $this->assertSame('2026-12-23', Planilla::vencimiento('2026-11', '99')->toDateString()); // 99 → 16.º hábil (el 8 es festivo)
    }

    public function test_reporte_del_mes_cerrado_suma_lo_aceptado_resta_notas_credito_y_calcula_la_planilla(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-11-05 10:00');
        Company::get()->update(['nit' => '1098675163']); // termina en 63: décimo día hábil
        $co = Contact::create(['tipo_documento' => '13', 'numero' => '91000001', 'nombre' => 'Cliente Colombia', 'tipo_persona' => '2', 'regimen' => '49', 'responsabilidades' => 'R-99-PN', 'pais' => 'CO', 'municipio' => '68276']);
        $cl = Contact::create(['tipo_documento' => '42', 'numero' => 'X1', 'nombre' => 'Cliente Chile', 'tipo_persona' => '2', 'regimen' => '49', 'responsabilidades' => 'R-99-PN', 'pais' => 'CL']);
        $doc = $this->doc(...);
        $doc('2026-10-02', $co, 1_000_000);
        $fac = $doc('2026-10-15', $cl, 12_000_000, ['moneda' => 'USD', 'trm' => 4000, 'total_moneda' => 3000]);
        $doc('2026-10-20', $cl, 2_000_000, ['tipo' => '91', 'referencia_id' => $fac->id, 'moneda' => 'USD', 'trm' => 4000, 'total_moneda' => 500]);
        $doc('2026-10-31', $cl, 5_000_000, ['estado' => 'rechazado']);
        $doc('2026-10-10', $co, 7_000_000, ['ambiente' => 'habilitacion']);
        $doc('2026-11-01', $co, 3_000_000);
        $doc('2026-03-10', $co, 50_000_000, ['origen' => 'xubio']); // acumulado del año

        $this->actingAs(User::factory()->create());
        $this->get('/reportes')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('reportes/index')
            ->where('mes', '2026-10') // por defecto, el último mes cerrado
            ->where('meses', ['2026-10', '2026-11'])
            ->where('cerrado', true)
            ->where('ingresos.total', 11_000_000)
            ->where('ingresos.exterior', 10_000_000)
            ->where('ingresos.colombia', 1_000_000)
            ->where('ingresos.por_moneda.USD', 2500)
            ->has('documentos', 3)
            ->where('planilla.periodo_pago', '2026-11')
            ->where('planilla.vence', '2026-11-17')
            ->where('planilla.presuncion.ibc', 1750905) // 11 M × 38,83 % × 40 % < 1 SMMLV
            ->where('planilla.sin_costos.ibc', 4400000)
            ->where('planilla.sin_costos.total', 550000 + 704000)
            ->where('anual.total', 61_000_000)
            ->where('anual.tope_iva', 3500 * 52374)
            ->where('anual.aportes', 218900 + 280200)
            ->where('anual.exenta_25', 15_125_225) // 25 % de (61.000.000 − 499.100)
        );

        $this->get('/reportes?mes=2026-11')->assertInertia(fn (Assert $p) => $p->where('mes', '2026-11')->where('cerrado', false)->where('ingresos.total', 3_000_000));
        $this->get('/reportes?mes=2026-09')->assertInertia(fn (Assert $p) => $p->where('mes', '2026-10')); // antes de octubre no hay reporte
    }

    private int $n = 0;

    /** Documento aceptado en producción; las facturas, pagadas en su fecha salvo que se indique pagado_el. */
    private function doc(string $fecha, Contact $contacto, float $total, array $extra = []): Document
    {
        $this->n++;

        return Document::create([
            'tipo' => '01', 'ambiente' => 'produccion', 'estado' => 'aceptado', 'prefijo' => 'T', 'numero' => $this->n, 'numero_completo' => "T{$this->n}",
            'fecha' => $fecha, 'hora' => '10:00:00-05:00', 'contact_id' => $contacto->id, 'lineas' => [],
            'subtotal' => $total, 'base' => 0, 'iva' => 0, 'total' => $total,
            'pagado_el' => ($extra['tipo'] ?? '01') === '91' ? null : $fecha, ...$extra,
        ]);
    }

    public function test_cuenta_lo_recibido_en_el_mes_del_pago_y_lista_lo_por_cobrar(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-11-05 10:00');
        $co = Contact::create(['tipo_documento' => '13', 'numero' => '91000001', 'nombre' => 'Cliente', 'tipo_persona' => '2', 'regimen' => '49', 'responsabilidades' => 'R-99-PN', 'pais' => 'CO', 'municipio' => '68276']);
        $debe = $this->doc('2026-10-05', $co, 4_000_000, ['pagado_el' => null]);           // trabajo hecho, sin pagar
        $this->doc('2026-11-02', $co, 6_000_000, ['pagado_el' => '2026-10-28']);           // pagó antes de la factura (Workana)
        $anulada = $this->doc('2026-10-10', $co, 3_000_000, ['pagado_el' => null]);       // el negocio se cayó…
        $this->doc('2026-10-20', $co, 3_000_000, ['tipo' => '91', 'referencia_id' => $anulada->id]); // …y se anuló: no resta nada
        $parcial = $this->doc('2026-10-12', $co, 5_000_000, ['pagado_el' => null]);
        $nc = $this->doc('2026-10-14', $co, 1_000_000, ['tipo' => '91', 'referencia_id' => $parcial->id]); // rebaja antes del pago
        $parcial->update(['pagado_el' => '2026-11-03']);

        $this->actingAs(User::factory()->create());
        $this->get('/reportes?mes=2026-10')->assertInertia(fn (Assert $p) => $p
            ->where('ingresos.total', 6_000_000)
            ->has('documentos', 1)
            ->where('anual.total', 6_000_000)
            ->has('por_cobrar', 1)
            ->where('por_cobrar.0.numero', $debe->numero_completo)
            ->where('por_cobrar.0.saldo', 4_000_000)
        );
        $this->get('/reportes?mes=2026-11')->assertInertia(fn (Assert $p) => $p->where('ingresos.total', 4_000_000)); // 5 M − rebaja de 1 M
        $this->get('/dashboard')->assertInertia(fn (Assert $p) => $p // el tablero muestra lo real del mes en curso
            ->where('kpis.recibido_mes', 4_000_000)
            ->where('kpis.facturado_mes', 6_000_000)
            ->where('kpis.por_cobrar', 4_000_000)
            ->where('kpis.por_cobrar_n', 1)
        );

        // Registrar el pago desde la factura lo pasa al mes en que se recibió
        $this->post(route('documentos.pago', $debe), ['pagado_el' => '2026-12-01'])->assertSessionHas('error'); // fecha futura
        $this->post(route('documentos.pago', $debe), ['pagado_el' => '2026-11-04'])->assertSessionHas('ok');
        $this->get('/reportes?mes=2026-11')->assertInertia(fn (Assert $p) => $p->where('ingresos.total', 8_000_000)->has('por_cobrar', 0));
        $this->post(route('documentos.pago', $debe), ['pagado_el' => ''])->assertSessionHas('ok'); // vuelve a quedar por cobrar
        $this->assertNull($debe->fresh()->pagado_el);
        $this->post(route('documentos.pago', $nc), ['pagado_el' => '2026-11-04'])->assertSessionHas('error'); // una nota crédito no se cobra
    }

    public function test_aviso_por_telegram_el_primer_dia_habil_una_sola_vez_y_reintenta_si_falla(): void
    {
        $this->seed(DatabaseSeeder::class);
        Company::get()->update(['nit' => '1098675163']);
        config(['services.telegram' => ['token' => 'TEST', 'secret' => 's', 'chats' => ['111']]]);
        $co = Contact::create(['tipo_documento' => '13', 'numero' => '91000001', 'nombre' => 'Cliente', 'tipo_persona' => '2', 'regimen' => '49', 'responsabilidades' => 'R-99-PN', 'pais' => 'CO', 'municipio' => '68276']);
        Document::create(['tipo' => '01', 'ambiente' => 'produccion', 'estado' => 'aceptado', 'prefijo' => 'T', 'numero' => 1, 'numero_completo' => 'T1',
            'fecha' => '2026-10-10', 'pagado_el' => '2026-10-10', 'hora' => '10:00:00-05:00', 'contact_id' => $co->id, 'lineas' => [], 'subtotal' => 20_000_000, 'base' => 0, 'iva' => 0, 'total' => 20_000_000]);
        $ok = true;
        Http::fake(['api.telegram.org/*' => function () use (&$ok) {
            return Http::response($ok ? ['ok' => true, 'result' => ['message_id' => 1]] : ['ok' => false, 'description' => 'caído']);
        }]);
        $mensajes = fn () => Http::recorded(fn (HttpRequest $r) => str_ends_with($r->url(), '/sendMessage'))->map(fn ($x) => $x[0]->data()['text'])->values();

        $this->travelTo('2026-11-02 08:00'); // festivo (Todos los Santos trasladado)
        $this->artisan('reportes:avisar')->assertSuccessful();
        $this->assertCount(0, $mensajes());

        $this->travelTo('2026-11-03 08:00'); // primer día hábil: Telegram falla y se reintenta a la hora siguiente
        $ok = false;
        $this->artisan('reportes:avisar')->assertFailed();
        $ok = true;
        $this->travelTo('2026-11-03 09:00');
        $this->artisan('reportes:avisar')->assertSuccessful();
        $this->artisan('reportes:avisar')->assertSuccessful(); // ya enviado: no repite
        $this->assertCount(2, $mensajes()); // el fallido y el bueno

        $texto = $mensajes()->last();
        foreach (['Reporte de octubre de 2026', '$20.000.000', 'martes 17 de noviembre', '<b>$885.400</b>', 'Sin restar costos: $2.360.000', '/reportes?mes=2026-10'] as $esperado) {
            $this->assertStringContainsString($esperado, $texto);
        }
        $this->assertStringContainsString('reportes:avisar', $this->withoutMockingConsoleOutput()->artisan('schedule:list') === 0 ? \Artisan::output() : '');
    }
}
