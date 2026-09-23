<?php

namespace Tests\Feature;

use App\Dian\Catalog;
use App\Models\Contact;
use App\Models\Document;
use App\Telegram\Asistente;
use Database\Seeders\DatabaseSeeder;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Tests\TestCase;

/** El bot: autorización, idempotencia, bucle con Claude (transporte HTTP falso) y la regla de oro: nada se emite sin el botón. */
class TelegramBotTest extends TestCase
{
    use RefreshDatabase;

    private const CHAT = '111';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config([
            'services.telegram' => ['token' => 'TEST', 'secret' => 'secreto', 'chats' => [self::CHAT]],
            'services.anthropic' => ['key' => 'sk-test', 'model' => 'claude-opus-5', 'effort' => 'medium'],
        ]);
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => []]),
            'www.datos.gov.co/*' => Http::response([['valor' => '4000.00', 'vigenciadesde' => '2026-09-23T00:00:00.000']]),
        ]);
        Cache::forget('trm');
    }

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

                return new Response(200, ['Content-Type' => 'application/json'], json_encode($r));
            }
        };
        $this->app->instance(Asistente::class, new Asistente($fake));

        return $fake;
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

    private function webhook(array $update, string $secreto = 'secreto')
    {
        return $this->postJson('/api/telegram/webhook', $update, ['X-Telegram-Bot-Api-Secret-Token' => $secreto]);
    }

    private static function texto(string $chat, string $t, int $id): array
    {
        return ['update_id' => $id, 'message' => ['message_id' => $id, 'chat' => ['id' => (int) $chat], 'text' => $t]];
    }

    /** @return array<int, array> cuerpos enviados a un método de la Bot API */
    private function enviados(string $metodo): array
    {
        return Http::recorded(fn (HttpRequest $r) => str_ends_with($r->url(), "/$metodo"))->map(fn ($p) => $p[0]->data())->all();
    }

    public function test_webhook_exige_el_secreto(): void
    {
        $this->webhook(self::texto(self::CHAT, 'hola', 1), 'otro')->assertForbidden();
        $this->postJson('/api/telegram/webhook', self::texto(self::CHAT, 'hola', 1))->assertForbidden();
    }

    public function test_chat_ajeno_solo_recibe_su_id_y_cada_update_se_procesa_una_vez(): void
    {
        $claude = $this->claude([]);
        $this->webhook(self::texto('999', 'factúrale a alguien', 7))->assertNoContent();
        $this->webhook(self::texto('999', 'factúrale a alguien', 7))->assertNoContent(); // reintento de Telegram

        $mensajes = $this->enviados('sendMessage');
        $this->assertCount(1, $mensajes);
        $this->assertSame('999', $mensajes[0]['chat_id']);
        $this->assertStringContainsString('<code>999</code>', $mensajes[0]['text']);
        $this->assertSame([], $claude->peticiones);
    }

    public function test_factura_en_lenguaje_natural_queda_en_borrador_y_no_se_emite(): void
    {
        $henry = Contact::create(['tipo_documento' => '42', 'numero' => '117220877', 'nombre' => 'Henry Díaz Aguilera', 'tipo_persona' => '2', 'regimen' => '49', 'responsabilidades' => 'R-99-PN', 'pais' => 'CL', 'ciudad' => 'Santiago', 'email' => 'henry@example.com']);
        $claude = $this->claude([
            self::msg('tool_use', [['type' => 'thinking', 'thinking' => '', 'signature' => 'firma-1'], self::herramienta('toolu_1', 'buscar_clientes', ['texto' => 'henry diaz'])]),
            self::msg('tool_use', [self::herramienta('toolu_2', 'consultar_trm', [])]),
            self::msg('tool_use', [self::herramienta('toolu_3', 'preparar_factura', ['cliente_id' => $henry->id, 'lineas' => [['descripcion' => 'Ajustes gestorpro', 'cantidad' => 1, 'precio' => 200]], 'moneda' => 'USD', 'tasa' => 4000])]),
            self::msg('end_turn', [['type' => 'text', 'text' => 'Te dejé el borrador para que lo revises.', 'citations' => null]]),
            self::msg('end_turn', [['type' => 'text', 'text' => 'Con gusto.', 'citations' => null]]),
        ]);

        $this->webhook(self::texto(self::CHAT, 'factúrale a henry diaz 200 dólares por ajustes de gestorpro', 10))->assertNoContent();

        // Petición a Claude: modelo, fallbacks, caché del prompt y herramientas
        $p = $claude->peticiones;
        $this->assertCount(4, $p);
        $this->assertSame('claude-opus-5', $p[0]['body']['model']);
        $this->assertSame('default', $p[0]['body']['fallbacks']);
        $this->assertStringContainsString('server-side-fallback-2026-07-01', $p[0]['beta']);
        $this->assertSame('ephemeral', $p[0]['body']['system'][0]['cache_control']['type']);
        $this->assertSame(['buscar_clientes', 'crear_cliente', 'listar_productos', 'consultar_trm', 'preparar_factura'], array_column($p[0]['body']['tools'], 'name'));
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

    public function test_no_responsable_de_iva_no_puede_facturar_con_iva(): void
    {
        $c = Contact::create(['tipo_documento' => '13', 'numero' => '1012345986', 'nombre' => 'Andrés Triana', 'tipo_persona' => '2', 'regimen' => '49', 'pais' => 'CO', 'municipio' => '11001', 'email' => 'a@example.com']);
        $claude = $this->claude([
            self::msg('tool_use', [self::herramienta('toolu_1', 'preparar_factura', ['cliente_id' => $c->id, 'lineas' => [['descripcion' => 'Web', 'cantidad' => 1, 'precio' => 100000, 'iva' => 19]]])]),
            self::msg('end_turn', [['type' => 'text', 'text' => 'Quité el IVA.', 'citations' => null]]),
        ]);

        $this->webhook(self::texto(self::CHAT, 'factura con iva', 20));

        $resultado = $claude->peticiones[1]['body']['messages'][2]['content'][0];
        $this->assertTrue($resultado['is_error']);
        $this->assertStringContainsString('no responsable de IVA', $resultado['content']);
        $this->assertFalse(collect($this->enviados('sendMessage'))->contains(fn ($x) => isset($x['reply_markup'])));
    }

    public function test_crear_cliente_resuelve_el_municipio_y_no_duplica(): void
    {
        $claude = $this->claude([
            self::msg('tool_use', [self::herramienta('toolu_1', 'crear_cliente', ['tipo_documento' => '31', 'numero' => '901.234.567', 'nombre' => 'Tiendas Aura SAS', 'tipo_persona' => '1', 'pais' => 'CO', 'municipio' => 'bucaramanga', 'email' => 'facturas@aura.co'])]),
            self::msg('tool_use', [self::herramienta('toolu_2', 'crear_cliente', ['tipo_documento' => '31', 'numero' => '901234567', 'nombre' => 'Tiendas Aura', 'tipo_persona' => '1', 'pais' => 'CO', 'municipio' => 'Bucaramanga'])]),
            self::msg('end_turn', [['type' => 'text', 'text' => 'Listo.', 'citations' => null]]),
        ]);

        $this->webhook(self::texto(self::CHAT, 'crea a Tiendas Aura', 30));

        $aura = Contact::where('numero', '901234567')->sole();
        $this->assertSame(['68001', Catalog::dv('901234567'), 'Tiendas Aura SAS'], [$aura->municipio, $aura->dv, $aura->nombre]);
        $this->assertStringContainsString('"ya_existia":true', $claude->peticiones[2]['body']['messages'][4]['content'][0]['content']);
    }

    public function test_emitir_dos_veces_o_cancelar_no_crea_documentos(): void
    {
        $datos = ['tipo' => '01', 'contact_id' => 1, 'lineas' => []];
        Cache::put('tg:borrador:aaaa', ['chat' => self::CHAT, 'datos' => $datos], 600);
        Cache::put('tg:borrador:bbbb', ['chat' => self::CHAT, 'datos' => $datos], 600);
        Cache::put('tg:borrador:cccc', ['chat' => '999', 'datos' => $datos], 600);
        Cache::add('tg:emitido:aaaa', true, 600); // ya se había pulsado

        $boton = fn (string $data, int $id) => ['update_id' => $id, 'callback_query' => ['id' => "cb$id", 'data' => $data, 'message' => ['message_id' => 5, 'chat' => ['id' => (int) self::CHAT]]]];
        $this->webhook($boton('emitir:aaaa', 40));
        $this->webhook($boton('cancelar:bbbb', 41));
        $this->webhook($boton('emitir:cccc', 42)); // borrador de otro chat

        $textos = array_column($this->enviados('sendMessage'), 'text');
        $this->assertSame(['Esa factura ya se emitió o se está emitiendo.', 'Cancelada. No se envió nada a la DIAN.'], array_slice($textos, 0, 2));
        $this->assertStringContainsString('ya no existe', $textos[2]);
        $this->assertNull(Cache::get('tg:borrador:bbbb'));
        $this->assertSame(0, Document::count());
    }
}
