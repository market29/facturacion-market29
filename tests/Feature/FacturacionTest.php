<?php

namespace Tests\Feature;

use App\Dian\Dian;
use App\Dian\Documents;
use App\Dian\YaProcesada;
use App\Models\Contact;
use App\Models\Document;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use RuntimeException;
use Tests\TestCase;

/** Valida la tubería XML → firma → CUFE/CUDE/CUDS → PDF con un certificado autofirmado (sin la DIAN). */
class FacturacionTest extends TestCase
{
    use RefreshDatabase;

    private Contact $contacto;

    private static function certificadoDePrueba(): string
    {
        $path = sys_get_temp_dir().'/m29-test.p12';
        if (! is_file($path)) {
            $key = openssl_pkey_new(['private_key_bits' => 2048]);
            $csr = openssl_csr_new(['commonName' => 'Prueba MARKET29'], $key);
            $cert = openssl_csr_sign($csr, null, $key, 365, ['digest_alg' => 'sha256']);
            openssl_pkcs12_export_to_file($cert, $path, $key, 'test');
        }

        return $path;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->useStoragePath(sys_get_temp_dir().'/m29-storage'); // no mezclar XML de prueba con los reales
        $this->seed(DatabaseSeeder::class);
        config(['dian.cert_path' => self::certificadoDePrueba(), 'dian.cert_password' => 'test', 'dian.software_id' => 'aae35b45-6f9a-4da5-a32c-78d63da52364', 'dian.pin' => '12345', 'dian.env' => 'habilitacion']);
        $this->contacto = Contact::create(['tipo_documento' => '31', 'numero' => '901210113', 'dv' => '9', 'nombre' => 'ADQUIRIENTE DE EJEMPLO', 'tipo_persona' => '1', 'regimen' => '48', 'responsabilidades' => 'O-13', 'direccion' => 'CR 9 A 99-07', 'municipio' => '11001', 'email' => 'cliente@ejemplo.com']);
    }

    public function test_factura_xml_firmado_cufe_y_codigo_de_seguridad(): void
    {
        $doc = Documents::crear(['tipo' => '01', 'contact_id' => $this->contacto->id, 'forma_pago' => '1', 'medio_pago' => '10', 'lineas' => [
            ['descripcion' => 'Desarrollo web', 'cantidad' => 1, 'precio' => 1000000, 'iva' => 19],
            ['descripcion' => 'Hosting (excluido)', 'cantidad' => 2, 'precio' => 50000, 'iva' => null],
        ]]);

        $this->assertSame('SETP990000000', $doc->numero_completo);
        $this->assertSame([1100000.0, 1000000.0, 190000.0, 1290000.0], [$doc->subtotal, $doc->base, $doc->iva, $doc->total]);

        $xml = file_get_contents($doc->xmlPath());
        $this->assertStringContainsString('<ds:Signature', $xml);
        $this->assertStringContainsString('<cbc:PayableAmount currencyID="COP">1290000.00</cbc:PayableAmount>', $xml);

        // CUFE = SHA384(NumFac FecFac HorFac ValFac 01 ValIVA 04 0.00 03 0.00 ValTot NitFac NumAdq ClaveTécnica Ambiente)
        $esperado = hash('sha384', "SETP990000000{$doc->fecha->toDateString()}{$doc->hora}1100000.0001190000.00040.00030.001290000.00000000000901210113fc8eac422eba16e22ffd8c6f94b3f40a6e38162c2");
        $this->assertSame($esperado, $doc->cufe);

        $csc = hash('sha384', 'aae35b45-6f9a-4da5-a32c-78d63da5236412345SETP990000000');
        $this->assertStringContainsString(">$csc</sts:SoftwareSecurityCode>", $xml);
        $this->assertStringContainsString("documentkey={$doc->cufe}", $xml);
        $this->assertStringStartsWith('%PDF', Documents::pdf($doc));
        $this->assertSame(1, Document::count());
    }

    public function test_nota_credito_y_documento_soporte_se_firman(): void
    {
        $fac = Documents::crear(['tipo' => '01', 'contact_id' => $this->contacto->id, 'lineas' => [['descripcion' => 'X', 'cantidad' => 1, 'precio' => 100, 'iva' => 19]]]);
        $nc = Documents::crear(['tipo' => '91', 'referencia_id' => $fac->id, 'concepto' => '2', 'lineas' => $fac->lineas]);
        $ds = Documents::crear(['tipo' => '05', 'contact_id' => $this->contacto->id, 'lineas' => [['descripcion' => 'Servicio freelance', 'cantidad' => 1, 'precio' => 500000, 'iva' => null]]]);

        $this->assertSame('NC1', $nc->numero_completo);
        $this->assertSame($fac->contact_id, $nc->contact_id);
        $this->assertSame(96, strlen($nc->cufe));
        $ncXml = file_get_contents($nc->xmlPath());
        $this->assertStringContainsString('<cbc:CreditNoteTypeCode>91</cbc:CreditNoteTypeCode>', $ncXml);
        $this->assertStringContainsString("<cbc:ReferenceID>{$fac->numero_completo}</cbc:ReferenceID>", $ncXml);
        $this->assertStringContainsString($fac->cufe, $ncXml);

        $this->assertSame('DS1', $ds->numero_completo);
        $this->assertSame(96, strlen($ds->cufe));
        $dsXml = file_get_contents($ds->xmlPath());
        $this->assertStringContainsString('CUDS-SHA384', $dsXml);
        $this->assertStringContainsString('<cbc:InvoiceTypeCode>05</cbc:InvoiceTypeCode>', $dsXml);
        $this->assertStringContainsString('<cac:InvoicePeriod>', $dsXml);
    }

    public function test_factura_en_dolares_se_firma_en_pesos_y_conserva_los_valores_pactados(): void
    {
        $doc = Documents::crear(['tipo' => '01', 'contact_id' => $this->contacto->id, 'moneda' => 'USD', 'trm' => 4000, 'lineas' => [
            ['descripcion' => 'Landing page', 'cantidad' => 1, 'precio' => 1500, 'iva' => null],
            ['descripcion' => 'Soporte', 'cantidad' => 2, 'precio' => 100.5, 'iva' => null],
        ]]);

        $this->assertSame('USD', $doc->moneda);
        $this->assertSame(4000.0, $doc->trm);
        $this->assertSame(6804000.0, $doc->total);           // (1500 + 201) × 4000, en COP
        $this->assertSame(1701.0, $doc->total_moneda);
        $this->assertEquals(1500, $doc->lineas[0]['precio_moneda']);
        $this->assertEquals(6000000, $doc->lineas[0]['precio']);

        $xml = file_get_contents($doc->xmlPath());
        $this->assertStringContainsString('<cbc:DocumentCurrencyCode listAgencyID="6" listAgencyName="United Nations Economic Commission for Europe" listID="ISO 4217 Alpha">COP</cbc:DocumentCurrencyCode>', $xml);
        $this->assertStringContainsString('<cbc:PayableAmount currencyID="COP">6804000.00</cbc:PayableAmount>', $xml);
        $this->assertStringContainsString('Valores pactados en USD: total USD 1701.00 a tasa de cambio 4000.00 COP por 1 USD', $xml);
        $this->assertStringNotContainsString('currencyID="USD"', $xml);

        $nc = Documents::crear(['tipo' => '91', 'referencia_id' => $doc->id, 'concepto' => '2', 'lineas' => [['descripcion' => 'Landing page', 'cantidad' => 1, 'precio' => 1500, 'iva' => null]]]);
        $this->assertSame('USD', $nc->moneda);
        $this->assertSame(6000000.0, $nc->total);
        $this->assertStringStartsWith('%PDF', Documents::pdf($doc));
    }

    public function test_sin_resolucion_falla_con_mensaje_claro(): void
    {
        config(['dian.env' => 'produccion']);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('No hay prefijo/resolución');
        Documents::crear(['tipo' => '01', 'contact_id' => $this->contacto->id, 'lineas' => [['descripcion' => 'X', 'cantidad' => 1, 'precio' => 1]]]);
    }

    public function test_reintento_de_algo_que_la_dian_ya_tenia_trae_su_veredicto_y_la_respuesta_por_cufe(): void
    {
        Mail::fake();
        $doc = Documents::crear(['tipo' => '01', 'contact_id' => $this->contacto->id, 'lineas' => [['descripcion' => 'X', 'cantidad' => 1, 'precio' => 100000]]]);
        config(['dian.test_set_id' => 'set-de-prueba']);
        $llamadas = [];
        Dian::$falso = function ($t) use (&$llamadas) {
            $llamadas[] = class_basename($t).(class_basename($t) === 'GetStatus' ? ":$t->trackId" : '');

            return class_basename($t) === 'GetStatus'
                ? '<Envelope><Body><R><IsValid>true</IsValid><StatusCode>00</StatusCode><StatusDescription>Procesado Correctamente.</StatusDescription><XmlBase64Bytes>'.base64_encode('<ApplicationResponse/>').'</XmlBase64Bytes></R></Body></Envelope>'
                : '<Envelope><Body><R><ErrorMessage><string>Regla: 90, Rechazo: Documento procesado anteriormente.</string></ErrorMessage><IsValid>false</IsValid><StatusCode>99</StatusCode></R></Body></Envelope>';
        };
        $this->beforeApplicationDestroyed(fn () => Dian::$falso = null);

        Documents::enviar($doc);

        $this->assertSame(['SendTestSetAsync', "GetStatus:$doc->cufe"], $llamadas);
        $this->assertSame(['aceptado', '00', true], [$doc->estado, $doc->dian_estado, $doc->tiene_respuesta]);
        $this->assertSame('<ApplicationResponse/>', file_get_contents($doc->respuestaPath()));
    }

    public function test_solo_se_aceptan_unidades_de_la_lista_de_la_dian(): void
    {
        $linea = fn ($u) => ['tipo' => '01', 'contact_id' => $this->contacto->id, 'forma_pago' => '1', 'medio_pago' => '10', 'moneda' => 'COP', 'lineas' => [['descripcion' => 'Mensualidad', 'cantidad' => 1, 'precio' => 1, 'unidad' => $u]]];
        foreach (['MON', 'E48'] as $u) { // rechazadas por la DIAN (FAV05)
            $this->assertTrue(Validator::make($linea($u), Documents::reglas())->fails(), $u);
        }
        foreach (['94', 'HUR', 'LUN'] as $u) {
            $this->assertFalse(Validator::make($linea($u), Documents::reglas())->fails(), $u);
        }
    }

    public function test_procesado_anteriormente_sin_validar_este_cufe_no_se_acepta_ni_se_rechaza(): void
    {
        $doc = Documents::crear(['tipo' => '01', 'contact_id' => $this->contacto->id, 'lineas' => [['descripcion' => 'X', 'cantidad' => 1, 'precio' => 100000]]]);
        config(['dian.test_set_id' => 'set-de-prueba']);
        Dian::$falso = fn ($t) => class_basename($t) === 'GetStatus'
            ? '<Envelope><Body><R><ErrorMessage><string>Regla: 90, Rechazo: Documento procesado anteriormente.</string></ErrorMessage><IsValid>false</IsValid><StatusCode>99</StatusCode></R></Body></Envelope>'
            : '<Envelope><Body><R><ErrorMessage><string>Regla: 90, Rechazo: Documento procesado anteriormente.</string></ErrorMessage><IsValid>false</IsValid><StatusCode>99</StatusCode></R></Body></Envelope>';
        $this->beforeApplicationDestroyed(fn () => Dian::$falso = null);

        try {
            Documents::enviar($doc);
            $this->fail('Debía avisar que la DIAN tiene otra versión');
        } catch (YaProcesada $e) {
            $this->assertStringContainsString('no con este CUFE', $e->getMessage());
        }
        $this->assertSame('firmado', $doc->fresh()->estado); // ni aceptado ni rechazado (descartable): la DIAN tiene ese número
    }

    public function test_refirmar_otro_dia_actualiza_la_fecha_de_emision(): void
    {
        $doc = Documents::crear(['tipo' => '01', 'contact_id' => $this->contacto->id, 'lineas' => [['descripcion' => 'X', 'cantidad' => 1, 'precio' => 100000]]]);
        @unlink($doc->zipPath()); // nunca enviada (el almacenamiento de prueba es compartido)
        $cufe = $doc->cufe;
        Documents::firmar($doc); // mismo día: mismo CUFE
        $this->assertSame($cufe, $doc->cufe);

        $this->travel(1)->days();
        Documents::firmar($doc->fresh()); // FAD09e: fecha de emisión = fecha de firma
        $doc->refresh();
        $this->assertSame(now()->toDateString(), $doc->fecha->toDateString());
        $this->assertNotSame($cufe, $doc->cufe);
        $this->assertSame('SETP990000000', $doc->numero_completo);
    }

    public function test_no_se_regenera_otro_dia_lo_que_ya_se_intento_enviar_ni_lo_que_esta_en_otra_moneda(): void
    {
        $enviada = Documents::crear(['tipo' => '01', 'contact_id' => $this->contacto->id, 'lineas' => [['descripcion' => 'X', 'cantidad' => 1, 'precio' => 100000]]]);
        file_put_contents($enviada->zipPath(), 'zip'); // hubo un intento de envío sin respuesta
        $usd = Documents::crear(['tipo' => '01', 'contact_id' => $this->contacto->id, 'moneda' => 'USD', 'trm' => 4000, 'lineas' => [['descripcion' => 'X', 'cantidad' => 1, 'precio' => 100]]]);
        $this->travel(1)->days();

        foreach ([[$enviada, 'reenvíala tal cual'], [$usd, 'tasa de cambio']] as [$doc, $motivo]) {
            try {
                Documents::firmar($doc->fresh());
                $this->fail("Debía negarse: $motivo");
            } catch (RuntimeException $e) {
                $this->assertStringContainsString($motivo, $e->getMessage());
            }
            $this->assertSame([$doc->cufe, $doc->fecha->toDateString()], [$doc->fresh()->cufe, $doc->fresh()->fecha->toDateString()]);
        }
    }

    public function test_panel_no_regenera_en_validacion_ni_acepta_unidades_fuera_de_la_lista(): void
    {
        $this->actingAs(User::factory()->create());
        $doc = Documents::crear(['tipo' => '01', 'contact_id' => $this->contacto->id, 'lineas' => [['descripcion' => 'X', 'cantidad' => 1, 'precio' => 100000]]]);
        $doc->update(['estado' => 'enviado']);
        $this->post(route('documentos.refirmar', $doc))->assertSessionHas('error');
        $this->assertSame('enviado', $doc->fresh()->estado);

        $this->post('/productos', ['nombre' => 'Mensualidad', 'precio' => 1, 'unidad' => 'MON'])->assertSessionHasErrors('unidad');
        $this->post('/productos', ['nombre' => 'Mensualidad', 'precio' => 1, 'unidad' => 'LUN'])->assertSessionHasNoErrors();
    }

    public function test_a_credito_lleva_vencimiento_al_xml_y_queda_por_cobrar(): void
    {
        $d = ['tipo' => '01', 'contact_id' => $this->contacto->id, 'forma_pago' => '2', 'medio_pago' => '47', 'moneda' => 'COP', 'lineas' => [['descripcion' => 'X', 'cantidad' => 1, 'precio' => 1000]]];
        $this->assertFalse(Validator::make($d, Documents::reglas(), Documents::MENSAJES)->fails());
        $this->assertSame(['El vencimiento no puede ser anterior a hoy.'], Validator::make([...$d, 'vencimiento' => now()->subDay()->toDateString()], Documents::reglas(), Documents::MENSAJES)->errors()->get('vencimiento'));

        $this->travelTo('2026-11-12 10:00');
        $doc = Documents::crear($d); // sin fecha: vence el último día del mes
        $xml = file_get_contents($doc->xmlPath());
        $this->assertStringContainsString('<cac:PaymentMeans>'."\n".'<cbc:ID>2</cbc:ID>', $xml);
        $this->assertStringContainsString('<cbc:PaymentDueDate>2026-11-30</cbc:PaymentDueDate>', $xml);
        $this->assertNull($doc->pagado_el); // por cobrar hasta registrar el pago
        $this->assertSame(now()->toDateString(), Documents::crear([...$d, 'forma_pago' => '1'])->pagado_el->toDateString()); // contado: pagada hoy
    }
}
