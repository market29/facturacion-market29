<?php

namespace Tests\Feature;

use App\Dian\Catalog;
use App\Mail\DocumentoMail;
use App\Models\Contact;
use App\Models\Document;
use App\Models\User;
use App\Telegram\Asistente;
use App\Telegram\Bot;
use Database\Seeders\DatabaseSeeder;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Tests\TestCase;

/** El bot: autorización, idempotencia, bucle con Claude (transporte HTTP falso) y la regla de oro: nada se emite sin el botón del borrador vigente. */
class TelegramBotTest extends TestCase
{
    use RefreshDatabase;

    private const CHAT = '111';

    private ?int $henryId = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->useStoragePath(sys_get_temp_dir().'/m29-storage-bot');
        $this->seed(DatabaseSeeder::class);
        config([
            'services.telegram' => ['token' => 'TEST', 'secret' => 'secreto', 'chats' => [self::CHAT]],
            'services.anthropic' => ['key' => 'sk-test', 'model' => 'claude-opus-5', 'effort' => 'medium'],
            'mail.copia' => 'hola@market29.dev',
        ]);
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 500]]),
            'www.datos.gov.co/*' => Http::response([['valor' => '4000.00', 'vigenciadesde' => '2026-09-23T00:00:00.000', 'vigenciahasta' => '2026-09-23T00:00:00.000']]),
        ]);
        Cache::flush();
    }

    /** Transporte HTTP falso para el SDK de Anthropic: registra cada petición y devuelve respuestas preparadas. */
    private function claude(array $respuestas): object
    {
        $fake = new class($respuestas) implements ClientInterface
        {
            public array $peticiones = [];

            public function __construct(private array $respuestas) {}

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $crudo = (string) $request->getBody();
                $this->peticiones[] = ['crudo' => $crudo, 'body' => json_decode($crudo, true), 'beta' => $request->getHeaderLine('anthropic-beta')];
                $r = array_shift($this->respuestas) ?? throw new \RuntimeException('El test no preparó más respuestas de Claude');
                $estado = $r['__estado'] ?? 200;
                unset($r['__estado']);

                return new Response($estado, ['Content-Type' => 'application/json'], json_encode($r));
            }
        };
        $this->app->instance(Asistente::class, new Asistente($fake));

        return $fake;
    }

    /** Sustituye el único punto que habla con la DIAN. */
    private function dianResponde(string $estado, array $errores = []): void
    {
        $this->app->bind(Bot::class, fn ($app) => new class($app->make(Asistente::class), $estado, $errores) extends Bot
        {
            public function __construct(Asistente $a, private string $estado, private array $errores)
            {
                parent::__construct($a);
            }

            protected function enviarDian(Document $doc): void
            {
                if ($this->estado === 'error') {
                    throw new \RuntimeException('Error 504: Gateway Timeout.');
                }
                file_put_contents($doc->respuestaPath(), '<ApplicationResponse><cbc:IssueDate>2026-09-23</cbc:IssueDate><cbc:IssueTime>10:00:00-05:00</cbc:IssueTime></ApplicationResponse>');
                $doc->update(['estado' => $this->estado, 'dian_estado' => $this->estado === 'aceptado' ? '00' : '99',
                    'dian_mensaje' => $this->estado === 'aceptado' ? 'Procesado Correctamente.' : 'Documento con errores en campos mandatorios.',
                    'dian_errores' => $this->errores ?: null, 'tiene_respuesta' => true]);
            }
        });
    }

    private function certificadoDePrueba(): void
    {
        $path = sys_get_temp_dir().'/m29-test.p12';
        if (! is_file($path)) {
            $key = openssl_pkey_new(['private_key_bits' => 2048]);
            $cert = openssl_csr_sign(openssl_csr_new(['commonName' => 'Prueba'], $key), null, $key, 365, ['digest_alg' => 'sha256']);
            openssl_pkcs12_export_to_file($cert, $path, $key, 'test');
        }
        config(['dian.cert_path' => $path, 'dian.cert_password' => 'test', 'dian.software_id' => 'aae35b45-6f9a-4da5-a32c-78d63da52364', 'dian.pin' => '12345', 'dian.env' => 'habilitacion']);
    }

    private static function msg(string $stop, array $content): array
    {
        return ['id' => 'msg_'.uniqid(), 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5', 'stop_reason' => $stop, 'stop_sequence' => null, 'stop_details' => null,
            'usage' => ['input_tokens' => 10, 'output_tokens' => 5], 'content' => $content];
    }

    private static function herramienta(string $id, string $nombre, array $input): array
    {
        return ['type' => 'tool_use', 'id' => $id, 'name' => $nombre, 'input' => $input ?: new \stdClass, 'caller' => ['type' => 'direct']];
    }

    private static function fin(string $texto): array
    {
        return self::msg('end_turn', [['type' => 'text', 'text' => $texto, 'citations' => null]]);
    }

    private function webhook(array $update, string $secreto = 'secreto')
    {
        return $this->postJson('/api/telegram/webhook', $update, ['X-Telegram-Bot-Api-Secret-Token' => $secreto]);
    }

    private static function texto(string $chat, string $t, int $id, string $tipo = 'private'): array
    {
        return ['update_id' => $id, 'message' => ['message_id' => $id, 'chat' => ['id' => (int) $chat, 'type' => $tipo], 'text' => $t]];
    }

    private static function boton(string $data, int $id, string $chat = self::CHAT): array
    {
        return ['update_id' => $id, 'callback_query' => ['id' => "cb$id", 'data' => $data, 'message' => ['message_id' => 500, 'chat' => ['id' => (int) $chat, 'type' => 'private']]]];
    }

    /** @return array<int, array> cuerpos enviados a un método de la Bot API */
    private function enviados(string $metodo): array
    {
        return Http::recorded(fn (HttpRequest $r) => str_ends_with($r->url(), "/$metodo"))->map(fn ($p) => $p[0]->data())->values()->all();
    }

    private function henry(): Contact
    {
        return Contact::create(['tipo_documento' => '42', 'numero' => '117220877', 'nombre' => 'Henry Díaz Aguilera', 'tipo_persona' => '2', 'regimen' => '49', 'responsabilidades' => 'R-99-PN', 'pais' => 'CL', 'ciudad' => 'Santiago', 'email' => 'henry@example.com']);
    }

    /** Pide una factura a Henry por USD y devuelve el id del borrador que quedó vigente. */
    private function prepararFacturaHenry(int $update, float $precio = 200): string
    {
        $this->henryId ??= $this->henry()->id;
        $this->claude([
            self::msg('tool_use', [self::herramienta('toolu_1', 'preparar_factura', ['cliente_id' => $this->henryId, 'lineas' => [['descripcion' => 'Ajustes gestorpro', 'cantidad' => 1, 'precio' => $precio]], 'moneda' => 'USD', 'tasa' => 4000])]),
            self::fin('Listo, revisa el borrador.'),
        ]);
        $this->webhook(self::texto(self::CHAT, "factúrale a henry $precio dólares", $update));

        return Cache::get('tg:activo:'.self::CHAT)['id'];
    }

    public function test_webhook_exige_el_secreto(): void
    {
        $this->webhook(self::texto(self::CHAT, 'hola', 1), 'otro')->assertForbidden();
        $this->postJson('/api/telegram/webhook', self::texto(self::CHAT, 'hola', 1))->assertForbidden();
    }

    public function test_chat_ajeno_solo_recibe_su_id_los_grupos_se_ignoran_y_cada_update_se_procesa_una_vez(): void
    {
        $claude = $this->claude([]);
        $this->webhook(self::texto('999', 'factúrale a alguien', 7))->assertNoContent();
        $this->webhook(self::texto('999', 'factúrale a alguien', 7))->assertNoContent(); // reintento de Telegram
        $this->webhook(self::texto(self::CHAT, 'factúrale a alguien', 8, 'group'))->assertNoContent(); // el id autorizado, pero en un grupo

        $mensajes = $this->enviados('sendMessage');
        $this->assertCount(1, $mensajes);
        $this->assertSame('999', $mensajes[0]['chat_id']);
        $this->assertStringContainsString('<code>999</code>', $mensajes[0]['text']);
        $this->assertSame([], $claude->peticiones);
    }

    public function test_factura_en_lenguaje_natural_queda_en_borrador_y_no_se_emite(): void
    {
        $henry = $this->henry();
        $claude = $this->claude([
            self::msg('tool_use', [['type' => 'thinking', 'thinking' => '', 'signature' => 'firma-1'], self::herramienta('toolu_1', 'buscar_clientes', ['texto' => 'henry diaz'])]),
            self::msg('tool_use', [self::herramienta('toolu_2', 'consultar_trm', [])]),
            self::msg('tool_use', [self::herramienta('toolu_3', 'preparar_factura', ['cliente_id' => $henry->id, 'lineas' => [['descripcion' => 'Ajustes gestorpro', 'cantidad' => 1, 'precio' => 200]], 'moneda' => 'USD', 'tasa' => 4000])]),
            self::fin('Te dejé el borrador para que lo revises.'),
            self::fin('Con gusto.'),
        ]);

        $this->webhook(self::texto(self::CHAT, 'factúrale a henry diaz 200 dólares por ajustes de gestorpro', 10))->assertNoContent();

        // Petición a Claude: modelo, fallbacks, caché del prompt y herramientas
        $p = $claude->peticiones;
        $this->assertCount(4, $p);
        $this->assertSame('claude-opus-5', $p[0]['body']['model']);
        $this->assertSame('default', $p[0]['body']['fallbacks']);
        $this->assertStringContainsString('server-side-fallback-2026-07-01', $p[0]['beta']);
        $this->assertSame('ephemeral', $p[0]['body']['system'][0]['cache_control']['type']);
        $this->assertSame(['buscar_clientes', 'crear_cliente', 'poner_alias', 'por_cobrar', 'registrar_pago', 'listar_productos', 'consultar_trm', 'preparar_factura'], array_column($p[0]['body']['tools'], 'name'));
        $this->assertStringContainsString('"properties":{}', $p[0]['crudo']); // herramientas sin parámetros: objeto, no lista

        // El historial vuelve intacto (incluida la firma del razonamiento) con el resultado de la herramienta
        $m = $p[1]['body']['messages'];
        $this->assertSame('firma-1', $m[1]['content'][0]['signature']);
        $this->assertSame('toolu_1', $m[2]['content'][0]['tool_use_id']);
        $this->assertStringContainsString('Henry', $m[2]['content'][0]['content']);
        $this->assertStringContainsString('4000', $p[2]['body']['messages'][4]['content'][0]['content']);

        // Nada emitido: solo el resumen armado por el sistema con los botones
        $this->assertSame(0, Document::count());
        $mensajes = $this->enviados('sendMessage');
        $resumen = collect($mensajes)->first(fn ($x) => isset($x['reply_markup']));
        $this->assertStringContainsString('Henry Díaz Aguilera', $resumen['text']);
        $this->assertStringContainsString('USD 200,00 × 4.000,00 = <b>$800.000</b>', $resumen['text']);
        $this->assertStringStartsWith('emitir:', $resumen['reply_markup']['inline_keyboard'][0][0]['callback_data']);
        $this->assertTrue(collect($mensajes)->contains(fn ($x) => $x['text'] === 'Te dejé el borrador para que lo revises.'));

        // El siguiente mensaje lleva la conversación anterior
        $this->webhook(self::texto(self::CHAT, 'gracias', 11));
        $this->assertCount(9, $claude->peticiones[4]['body']['messages']);
    }

    public function test_emitir_crea_envia_a_la_dian_manda_el_correo_y_devuelve_el_pdf(): void
    {
        $this->certificadoDePrueba();
        Mail::fake();
        $id = $this->prepararFacturaHenry(50);
        $this->dianResponde('aceptado');

        $this->webhook(self::boton("emitir:$id", 51));

        $doc = Document::sole();
        $this->assertSame(['aceptado', 'USD', 4000.0, 800000.0, 200.0], [$doc->estado, $doc->moneda, $doc->trm, $doc->total, $doc->total_moneda]);
        $this->assertSame('Henry Díaz Aguilera', $doc->contact->nombre);
        Mail::assertSent(DocumentoMail::class, fn ($m) => $m->hasTo('henry@example.com') && ! $m->hasBcc('hola@market29.dev')); // la copia a hola@ es solo la de archivo
        $this->assertCount(1, $this->enviados('sendDocument'));
        $this->assertTrue(collect($this->enviados('sendMessage'))->contains(fn ($x) => str_contains($x['text'], "{$doc->numero_completo} aceptada por la DIAN") && str_contains($x['text'], 'enviada a henry@example.com')));

        // El mismo botón otra vez: no se emite de nuevo
        $this->webhook(self::boton("emitir:$id", 52));
        $this->assertSame(1, Document::count());
    }

    public function test_si_la_dian_no_responde_la_misma_factura_se_reenvia_con_el_boton(): void
    {
        $this->certificadoDePrueba();
        Mail::fake();
        $id = $this->prepararFacturaHenry(55);
        $this->dianResponde('error');

        $this->webhook(self::boton("emitir:$id", 56));

        $doc = Document::sole();
        $this->assertSame('firmado', $doc->estado);
        Mail::assertNothingSent();
        $aviso = collect($this->enviados('sendMessage'))->last();
        $this->assertStringContainsString('504', $aviso['text']);
        $this->assertSame("reenviar:$doc->id", $aviso['reply_markup']['inline_keyboard'][0][0]['callback_data']);

        $this->dianResponde('aceptado');
        $this->webhook(self::boton("reenviar:$doc->id", 57));

        $this->assertSame(['aceptado', 1], [$doc->fresh()->estado, Document::count()]);
        Mail::assertSent(DocumentoMail::class, fn ($m) => $m->hasTo('henry@example.com'));
        $this->assertCount(1, $this->enviados('sendDocument'));

        // Ya aceptada: el botón viejo no reenvía nada
        $this->webhook(self::boton("reenviar:$doc->id", 58));
        $this->assertStringContainsString('ya no está pendiente', collect($this->enviados('sendMessage'))->last()['text']);
        Mail::assertSentCount(1);
    }

    public function test_rechazo_de_la_dian_se_informa_y_no_se_envia_correo(): void
    {
        $this->certificadoDePrueba();
        Mail::fake();
        $id = $this->prepararFacturaHenry(60);
        $this->dianResponde('rechazado', ['Regla: FAK61, Rechazo: …']);

        $this->webhook(self::boton("emitir:$id", 61));

        $doc = Document::sole();
        $this->assertSame('rechazado', $doc->estado);
        Mail::assertNothingSent();
        $aviso = collect($this->enviados('sendMessage'))->last();
        $this->assertStringContainsString('<b>rechazó</b>', $aviso['text']);
        $this->assertStringContainsString('FAK61', $aviso['text']);
        $this->assertSame("descartar:$doc->id", $aviso['reply_markup']['inline_keyboard'][0][0]['callback_data']);

        // Descartar la borra y libera el número para pedirla de nuevo corregida
        $consecutivo = $doc->resolution->consecutivo;
        $this->webhook(self::boton("descartar:$doc->id", 62));
        $this->assertSame(0, Document::count());
        $this->assertSame($consecutivo - 1, $doc->resolution->fresh()->consecutivo);
        $this->webhook(self::boton("descartar:$doc->id", 63));
        $this->assertStringContainsString('ya no se puede descartar', collect($this->enviados('sendMessage'))->last()['text']);
    }

    public function test_al_corregir_solo_el_borrador_nuevo_se_puede_emitir(): void
    {
        $viejo = $this->prepararFacturaHenry(70, 200);
        $nuevo = $this->prepararFacturaHenry(72, 250);
        $this->assertNotSame($viejo, $nuevo);
        $this->assertNull(Cache::get("tg:borrador:$viejo"));

        // Al preparar el nuevo se le quitaron los botones al resumen anterior
        $this->assertNotEmpty(array_filter($this->enviados('editMessageReplyMarkup'), fn ($x) => $x['message_id'] === 500 && $x['reply_markup']['inline_keyboard'] === []));

        $this->webhook(self::boton("emitir:$viejo", 74));
        $this->assertSame(0, Document::count());
        $this->assertStringContainsString('ya no está vigente', collect($this->enviados('sendMessage'))->last()['text']);

        // /nuevo también invalida el borrador vigente
        $this->webhook(self::texto(self::CHAT, '/nuevo', 75));
        $this->webhook(self::boton("emitir:$nuevo", 76));
        $this->assertSame(0, Document::count());
    }

    public function test_cancelar_y_emitir_comparten_candado_y_un_chat_ajeno_no_puede_pulsar(): void
    {
        $id = $this->prepararFacturaHenry(80);
        Cache::add("tg:decidido:$id", 'cancelar', 600); // la otra pulsación llegó primero

        $this->webhook(self::boton("emitir:$id", 81));
        $this->assertSame('Ese borrador ya se canceló. No se emitió nada.', collect($this->enviados('sendMessage'))->last()['text']);

        $this->webhook(self::boton("emitir:$id", 82, '999')); // chat no autorizado
        $this->assertSame(0, Document::count());
    }

    public function test_no_responsable_de_iva_no_puede_facturar_con_iva(): void
    {
        $c = Contact::create(['tipo_documento' => '13', 'numero' => '1012345986', 'nombre' => 'Andrés Triana', 'tipo_persona' => '2', 'regimen' => '49', 'pais' => 'CO', 'municipio' => '11001', 'email' => 'a@example.com']);
        $claude = $this->claude([
            self::msg('tool_use', [self::herramienta('toolu_1', 'preparar_factura', ['cliente_id' => $c->id, 'lineas' => [['descripcion' => 'Web', 'cantidad' => 1, 'precio' => 100000, 'iva' => 19]]])]),
            self::fin('Quité el IVA.'),
        ]);

        $this->webhook(self::texto(self::CHAT, 'factura con iva', 20));

        $resultado = $claude->peticiones[1]['body']['messages'][2]['content'][0];
        $this->assertTrue($resultado['is_error']);
        $this->assertStringContainsString('no responsable de IVA', $resultado['content']);
        $this->assertFalse(collect($this->enviados('sendMessage'))->contains(fn ($x) => isset($x['reply_markup'])));
    }

    public function test_crear_cliente_resuelve_el_municipio_normaliza_el_nit_y_no_duplica(): void
    {
        $claude = $this->claude([
            self::msg('tool_use', [self::herramienta('toolu_1', 'crear_cliente', ['tipo_documento' => '31', 'numero' => 'NIT 901.234.567', 'nombre' => 'Tiendas Aura SAS', 'tipo_persona' => '1', 'pais' => 'CO', 'municipio' => 'bucaramanga', 'email' => 'facturas@aura.co'])]),
            self::msg('tool_use', [self::herramienta('toolu_2', 'crear_cliente', ['tipo_documento' => '31', 'numero' => '901234567', 'nombre' => 'Tiendas Aura', 'tipo_persona' => '1', 'pais' => 'CO', 'municipio' => 'Bucaramanga'])]),
            self::fin('Listo.'),
        ]);

        $this->webhook(self::texto(self::CHAT, 'crea a Tiendas Aura', 30));

        $aura = Contact::where('numero', '901234567')->sole();
        $this->assertSame(['68001', Catalog::dv('901234567'), 'Tiendas Aura SAS'], [$aura->municipio, $aura->dv, $aura->nombre]);
        $this->assertStringContainsString('"ya_existia":true', $claude->peticiones[2]['body']['messages'][4]['content'][0]['content']);
    }

    public function test_alias_interno_se_guarda_por_el_bot_y_encuentra_al_cliente(): void
    {
        $henry = $this->henry();
        $claude = $this->claude([
            self::msg('tool_use', [self::herramienta('toolu_1', 'poner_alias', ['cliente_id' => $henry->id, 'alias' => '  GestorPro, el chileno '])]),
            self::msg('tool_use', [self::herramienta('toolu_2', 'buscar_clientes', ['texto' => 'gestorpro'])]),
            self::msg('tool_use', [self::herramienta('toolu_3', 'crear_cliente', ['tipo_documento' => '50', 'numero' => '30-71234567-8', 'nombre' => 'Hewa Digital SAS', 'alias' => 'hewa', 'tipo_persona' => '1', 'pais' => 'AR', 'ciudad' => 'Buenos Aires'])]),
            self::msg('tool_use', [self::herramienta('toolu_4', 'buscar_clientes', ['texto' => 'el chilenó'])]), // sin importar tildes
            self::fin('Listo.'),
        ]);

        $this->webhook(self::texto(self::CHAT, 'a Henry dile gestorpro y crea a Hewa', 40));

        $this->assertSame('GestorPro, el chileno', $henry->fresh()->alias);
        $this->assertSame('hewa', Contact::where('numero', '30712345678')->sole()->alias);
        $resultado = fn (int $i) => json_decode($claude->peticiones[$i]['body']['messages'][array_key_last($claude->peticiones[$i]['body']['messages'])]['content'][0]['content'], true);
        $this->assertSame([$henry->id], array_column($resultado(2), 'id')); // encontrado por el alias
        $this->assertSame('GestorPro, el chileno', $resultado(2)[0]['alias']);
        $this->assertSame([$henry->id], array_column($resultado(4), 'id'));

        // En el panel, un alias en blanco queda vacío
        $this->actingAs(User::factory()->create());
        $this->put(route('contactos.update', $henry), [...$henry->fresh()->only(['tipo_documento', 'numero', 'nombre', 'tipo_persona', 'regimen', 'pais', 'ciudad']), 'alias' => '   '])->assertSessionHasNoErrors();
        $this->assertNull($henry->fresh()->alias);
    }

    public function test_por_cobrar_y_registrar_pago_desde_el_bot(): void
    {
        $this->travelTo('2026-11-20 10:00');
        $henry = $this->henry();
        $doc = Document::create(['tipo' => '01', 'ambiente' => 'produccion', 'estado' => 'aceptado', 'prefijo' => 'M29', 'numero' => 30, 'numero_completo' => 'M2930',
            'fecha' => '2026-11-10', 'hora' => '10:00:00-05:00', 'contact_id' => $henry->id, 'forma_pago' => '2', 'lineas' => [],
            'subtotal' => 800000, 'base' => 0, 'iva' => 0, 'total' => 800000, 'moneda' => 'USD', 'trm' => 4000, 'total_moneda' => 200]);
        $claude = $this->claude([
            self::msg('tool_use', [self::herramienta('toolu_1', 'por_cobrar', [])]),
            self::msg('tool_use', [self::herramienta('toolu_2', 'registrar_pago', ['numero' => 'm29 30', 'fecha' => '2026-11-30'])]), // futura: no
            self::msg('tool_use', [self::herramienta('toolu_3', 'registrar_pago', ['numero' => 'M2930', 'fecha' => '2026-11-18'])]),
            self::fin('Listo.'),
        ]);

        $this->webhook(self::texto(self::CHAT, 'qué me deben? henry me pagó el 18', 41));

        $resultado = fn (int $i) => $claude->peticiones[$i]['body']['messages'][array_key_last($claude->peticiones[$i]['body']['messages'])]['content'][0];
        $this->assertSame([['M2930', 800000, 200]], array_map(fn ($p) => [$p['numero'], $p['saldo_cop'], $p['total_moneda']], json_decode($resultado(1)['content'], true)));
        $this->assertTrue($resultado(2)['is_error'] ?? false);
        $this->assertSame('2026-11-18', $doc->fresh()->pagado_el->toDateString());
        $this->assertStringContainsString('"pagada_el":"2026-11-18"', $resultado(3)['content']);
    }

    public function test_panel_web_normaliza_el_numero_antes_de_validar(): void
    {
        $this->actingAs(User::first());
        $datos = ['tipo_documento' => '31', 'numero' => 'NIT 901.234.567', 'nombre' => 'Aura', 'tipo_persona' => '1', 'regimen' => '49', 'pais' => 'CO', 'municipio' => '68001'];

        $this->post('/contactos', $datos)->assertSessionHasNoErrors();
        $this->assertSame(['901234567', Catalog::dv('901234567')], [Contact::sole()->numero, Contact::sole()->dv]);

        // El mismo NIT escrito con puntos es un duplicado: error de validación, no un 500
        $this->post('/contactos', ['numero' => '901.234.567'] + $datos)->assertSessionHasErrors('numero');

        // Los documentos del exterior sí conservan letras
        $this->post('/contactos', ['tipo_documento' => '50', 'numero' => 'rde-240830-dh1', 'pais' => 'MX', 'municipio' => null, 'ciudad' => 'CDMX'] + $datos)->assertSessionHasNoErrors();
        $this->assertTrue(Contact::where('numero', 'RDE240830DH1')->exists());
    }

    public function test_historial_rechazado_por_el_api_se_reinicia_en_vez_de_bloquear_el_chat(): void
    {
        Cache::put('tg:hist:'.self::CHAT, [['role' => 'user', 'content' => 'viejo'], ['role' => 'assistant', 'content' => [['type' => 'text', 'text' => 'ok']]]], 600);
        $claude = $this->claude([
            ['__estado' => 400, 'type' => 'error', 'error' => ['type' => 'invalid_request_error', 'message' => 'historial inválido']],
            self::fin('Hola de nuevo.'),
        ]);

        $this->webhook(self::texto(self::CHAT, 'hola', 90));

        $this->assertCount(3, $claude->peticiones[0]['body']['messages']);
        $this->assertCount(1, $claude->peticiones[1]['body']['messages']);
        $this->assertSame('Hola de nuevo.', collect($this->enviados('sendMessage'))->last()['text']);
    }

    public function test_un_resumen_largo_se_parte_y_los_botones_van_con_el_total(): void
    {
        $henry = $this->henry();
        $lineas = array_map(fn ($i) => ['descripcion' => "Servicio $i ".str_repeat('detalle ', 35), 'cantidad' => 1, 'precio' => 10], range(1, 15));
        $this->claude([self::msg('tool_use', [self::herramienta('toolu_1', 'preparar_factura', ['cliente_id' => $henry->id, 'lineas' => $lineas, 'moneda' => 'USD', 'tasa' => 4000])]), self::fin('Listo.')]);

        $this->webhook(self::texto(self::CHAT, 'factura larga', 95));

        $resumen = array_values(array_filter($this->enviados('sendMessage'), fn ($x) => str_contains($x['text'], 'Servicio') || str_contains($x['text'], 'Total')));
        $this->assertGreaterThan(1, count($resumen));
        foreach ($resumen as $i => $x) {
            $this->assertLessThanOrEqual(4096, mb_strlen($x['text']));
            $this->assertSame($i === count($resumen) - 1, isset($x['reply_markup']));
        }
        $this->assertStringContainsString('<b>Total:</b>', end($resumen)['text']);
        $this->assertStringContainsString('15 líneas', end($resumen)['text']);
    }
}
