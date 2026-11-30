<?php

namespace App\Telegram;

use Anthropic\Client;
use Anthropic\Core\Exceptions\BadRequestException;
use App\Dian\Catalog;
use App\Dian\Dian;
use App\Dian\Documents;
use App\Http\Controllers\TrmController;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Document;
use App\Models\Product;
use App\Models\Resolution;
use App\Reportes\Reporte;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Psr\Http\Client\ClientInterface;
use RuntimeException;

/**
 * Claude entiende los mensajes y usa herramientas sobre la base de datos.
 * Nunca emite ni envía nada a la DIAN: solo deja borradores que el usuario confirma con un botón.
 */
class Asistente
{
    const VUELTAS = 8;          // llamadas a Claude por mensaje

    const HISTORIAL = 40;       // mensajes que se recuerdan por chat

    const TTL_HISTORIAL = 3 * 3600;

    const TTL_BORRADOR = 1800;

    const SEGUNDOS = 240;       // techo por mensaje: Telegram no espera y un worker de PHP-FPM no debe quedar ocupado

    const SISTEMA = <<<'TXT'
Eres el asistente de facturación electrónica de MARKET29 (Deryan Joan Monsalve Barajas, persona natural, no responsable de IVA, Floridablanca, Colombia). Deryan te escribe por Telegram para crear clientes y preparar facturas electrónicas de venta.

Cómo trabajas:
- Antes de crear un cliente, búscalo con buscar_clientes. Si ya existe, úsalo; no lo dupliques. Si hay varias coincidencias posibles, pregunta cuál es.
- Deryan a veces nombra a los clientes por un alias interno (un proyecto, un apodo); buscar_clientes también busca por alias. Si te pide recordar cómo le dice a un cliente, guárdalo con poner_alias. El alias es interno: nunca va en la factura.
- Para crear un cliente necesitas tipo y número de documento, nombre, tipo de persona y país; en Colombia también el municipio. Pide el correo: sin él la factura no se le puede enviar. Si falta un dato que no puedas deducir con certeza, pregúntalo en una sola pregunta corta. Nunca inventes números de documento ni correos.
- Tipos de documento: 13 cédula, 31 NIT (sin dígito de verificación; el sistema lo calcula), 22 cédula de extranjería, 41 pasaporte, 42 documento de identificación extranjero, 50 NIT de otro país. Empresas del exterior suelen ser 50; personas del exterior, 42 o 41.
- Deryan no es responsable de IVA: las líneas van sin IVA.
- Si el valor está en dólares, euros u otra moneda, prepara la factura en esa moneda con los precios en esa moneda. Para USD consulta la TRM oficial con consultar_trm y úsala como tasa, salvo que Deryan indique otra; para otras monedas pídele la tasa.
- Si menciona un servicio que podría estar guardado, revisa listar_productos para tomar su nombre y precio.
- Por defecto: pago de contado por transferencia bancaria (medio 47). Si Deryan dice que aún no le han pagado o que el cliente paga después de recibir la factura, prepárala a crédito (forma_pago 2): vence el último día del mes salvo que diga otra fecha, y queda por cobrar.
- Los ingresos se reportan cuando se reciben. Cuando Deryan diga que le pagaron una factura, regístralo con registrar_pago (con la fecha que diga; si no la dice, hoy). Si dice que no le han pagado una que quedó de contado, márcala por cobrar con registrar_pago y pagada=false. Para saber qué le deben, usa por_cobrar.
- Cuando tengas cliente e ítems, llama preparar_factura. Eso no emite nada: el sistema le muestra a Deryan el resumen con botones para emitirla o cancelarla. Tú no puedes emitir facturas ni enviarlas a la DIAN, y no digas que ya se emitió.
- Si te pide algo que no puedes hacer con tus herramientas (anular, notas crédito, reportes), dile que lo haga desde el panel web.

Responde en español, breve y en texto plano (sin Markdown).
TXT;

    private ?string $borrador = null;

    public function __construct(private ?ClientInterface $transporter = null) {}

    /** @return array{texto: string, borrador: ?string} */
    public function responder(string $chat, string $texto): array
    {
        $this->borrador = null;
        $previo = Cache::get("tg:hist:$chat", []);
        $hist = [...$previo, ['role' => 'user', 'content' => $texto]];

        try {
            [$hist, $respuesta] = $this->conversar($hist, $chat);
        } catch (BadRequestException $e) {
            if (! $previo) {
                throw $e;
            }
            // Un historial que el API ya no acepta no debe bloquear el chat: se empieza de cero
            [$hist, $respuesta] = $this->conversar([['role' => 'user', 'content' => $texto]], $chat);
        }

        Cache::put("tg:hist:$chat", $this->recortar($hist), self::TTL_HISTORIAL);

        return ['texto' => $respuesta, 'borrador' => $this->borrador];
    }

    public function olvidar(string $chat): void
    {
        Cache::forget("tg:hist:$chat");
    }

    /** Bucle de herramientas. Devuelve el historial actualizado y el texto final de Claude. */
    private function conversar(array $hist, string $chat): array
    {
        $inicio = microtime(true);
        for ($i = 0; $i < self::VUELTAS && microtime(true) - $inicio < self::SEGUNDOS; $i++) {
            $r = $this->llamar($hist);

            if (! in_array($r['stop_reason'], ['tool_use', 'end_turn'], true)) {
                // max_tokens o refusal: el turno queda fuera del historial (un tool_use sin respuesta lo rompería)
                return [$hist, $r['stop_reason'] === 'refusal'
                    ? 'No puedo ayudarte con eso.'
                    : 'Mi respuesta quedó incompleta. Intenta de nuevo con un mensaje más corto.'];
            }

            $hist[] = ['role' => 'assistant', 'content' => $r['content']];
            if ($r['stop_reason'] === 'end_turn') {
                return [$hist, $this->texto($r['content'])];
            }

            $resultados = [];
            foreach ($r['content'] as $b) {
                if (($b['type'] ?? '') === 'tool_use') {
                    $resultados[] = $this->resultado($b, $chat);
                }
            }
            $hist[] = ['role' => 'user', 'content' => $resultados];
        }

        return [$hist, 'Me enredé con esa solicitud. ¿Me la repites con más detalle?'];
    }

    /** Llamada al API. Devuelve los bloques en formato del API (JSON plano) para guardarlos tal cual. */
    protected function llamar(array $mensajes): array
    {
        // El SDK no aplica timeout por sí mismo: lo pone el transporte HTTP
        $cliente = new Client(
            apiKey: config('services.anthropic.key'),
            requestOptions: [
                'transporter' => $this->transporter ?? new \GuzzleHttp\Client(['timeout' => 120, 'connect_timeout' => 10]),
                'maxRetries' => $this->transporter ? 0 : 1,
            ],
        );
        $m = $cliente->beta->messages->create(
            maxTokens: 16000,
            messages: $mensajes,
            model: config('services.anthropic.model'),
            fallbacks: 'default',
            outputConfig: ['effort' => config('services.anthropic.effort')],
            system: [
                ['type' => 'text', 'text' => self::SISTEMA, 'cacheControl' => ['type' => 'ephemeral']],
                ['type' => 'text', 'text' => $this->contexto()],
            ],
            tools: self::herramientas(),
            betas: ['server-side-fallback-2026-07-01'],
        );
        $stop = $m->stopReason instanceof \BackedEnum ? $m->stopReason->value : (string) $m->stopReason;

        return ['stop_reason' => $stop, 'content' => json_decode(json_encode($m->content), true)];
    }

    /** Contexto que cambia (va después del bloque en caché para no invalidarlo). */
    private function contexto(): string
    {
        return 'Hoy es '.now()->toDateString().'. Ambiente DIAN: '.(Dian::ambiente() === 'produccion' ? 'producción (las facturas emitidas tienen validez fiscal)' : 'habilitación (pruebas)').'.';
    }

    private function resultado(array $bloque, string $chat): array
    {
        try {
            $salida = $this->ejecutar($bloque['name'], (array) ($bloque['input'] ?? []), $chat);
            $error = false;
        } catch (ValidationException $e) {
            $salida = 'Datos inválidos: '.implode(' ', Arr::flatten($e->errors()));
            $error = true;
        } catch (\Throwable $e) {
            $salida = $e->getMessage();
            $error = true;
        }

        return ['type' => 'tool_result', 'tool_use_id' => $bloque['id'], 'content' => is_string($salida) ? $salida : json_encode($salida, JSON_UNESCAPED_UNICODE)]
            + ($error ? ['is_error' => true] : []);
    }

    private function ejecutar(string $herramienta, array $in, string $chat): mixed
    {
        return match ($herramienta) {
            'buscar_clientes' => $this->buscarClientes((string) ($in['texto'] ?? '')),
            'crear_cliente' => $this->crearCliente($in),
            'poner_alias' => $this->ponerAlias($in),
            'por_cobrar' => Reporte::porCobrar()->map(fn (Document $d) => [
                'numero' => $d->numero_completo, 'cliente' => $d->contact->nombre, 'alias' => $d->contact->alias, 'emitida' => $d->fecha->toDateString(),
                'vence' => $d->vencimiento?->toDateString(), 'saldo_cop' => $d->saldo, 'moneda' => $d->moneda, 'total_moneda' => $d->total_moneda,
            ])->all(),
            'registrar_pago' => $this->registrarPago($in),
            'listar_productos' => Product::orderBy('nombre')->get(['id', 'codigo', 'nombre', 'precio', 'iva', 'unidad'])->toArray(),
            'consultar_trm' => TrmController::actual() ?? throw new RuntimeException('La TRM oficial no está disponible ahora; pídele la tasa a Deryan.'),
            'preparar_factura' => $this->prepararFactura($in, $chat),
            default => throw new RuntimeException("Herramienta desconocida: $herramienta"),
        };
    }

    private function buscarClientes(string $texto): array
    {
        $palabras = array_filter(explode(' ', self::norm($texto, ' ')));
        $digitos = preg_replace('/[^0-9A-Za-z]/', '', $texto);
        if (! $palabras) {
            return [];
        }

        return Contact::withCount('documents')->get()
            ->filter(function (Contact $c) use ($palabras, $digitos) {
                $nombre = self::norm("{$c->nombre} {$c->alias}", ' ');

                return collect($palabras)->every(fn ($p) => str_contains($nombre, $p))
                    || (strlen($digitos) >= 4 && str_contains($c->numero, $digitos));
            })
            ->take(10)
            ->map(fn (Contact $c) => $this->ficha($c))
            ->values()
            ->all();
    }

    private function crearCliente(array $in): array
    {
        $pais = strtoupper((string) ($in['pais'] ?? 'CO'));
        $datos = [
            'tipo_documento' => (string) ($in['tipo_documento'] ?? ''),
            'numero' => (string) ($in['numero'] ?? ''),
            'nombre' => trim((string) ($in['nombre'] ?? '')),
            'alias' => $in['alias'] ?? null,
            'tipo_persona' => (string) ($in['tipo_persona'] ?? ''),
            'regimen' => (string) ($in['regimen'] ?? '49'),
            'responsabilidades' => $in['responsabilidades'] ?? null,
            'direccion' => $in['direccion'] ?? null,
            'pais' => $pais,
            'municipio' => $pais === 'CO' ? $this->municipio((string) ($in['municipio'] ?? ''), (string) ($in['departamento'] ?? '')) : null,
            'ciudad' => $pais === 'CO' ? null : ($in['ciudad'] ?? null),
            'telefono' => $in['telefono'] ?? null,
            'email' => $in['email'] ?? null,
        ];

        $existente = Contact::where('tipo_documento', $datos['tipo_documento'])
            ->where('numero', preg_replace('/[^0-9A-Za-z]/', '', $datos['numero']))->first();
        if ($existente) {
            return ['ya_existia' => true] + $this->ficha($existente);
        }

        return ['creado' => true] + $this->ficha(Contact::create(Contact::validar($datos)));
    }

    private function registrarPago(array $in): array
    {
        $numero = strtoupper(preg_replace('/\s+/', '', (string) ($in['numero'] ?? '')));
        $doc = Document::where('ambiente', 'produccion')->where('numero_completo', $numero)->first()
            ?? throw new RuntimeException("No encontré la factura $numero en producción.");
        $pagada = (bool) ($in['pagada'] ?? true);
        Documents::registrarPago($doc, $pagada ? ((string) ($in['fecha'] ?? '') ?: now()->toDateString()) : null);

        return ['numero' => $doc->numero_completo, 'cliente' => $doc->contact->nombre, 'pagada_el' => $doc->pagado_el?->toDateString() ?? 'por cobrar', 'total_cop' => $doc->total];
    }

    /** Reemplaza el alias interno del cliente (vacío lo borra). */
    private function ponerAlias(array $in): array
    {
        $c = Contact::find((int) ($in['cliente_id'] ?? 0)) ?? throw new RuntimeException('No existe ese cliente; búscalo primero con buscar_clientes.');
        $alias = Validator::make(['alias' => $in['alias'] ?? null], ['alias' => 'nullable|string|max:200'])->validate()['alias'];
        $c->update(['alias' => trim((string) $alias) ?: null]);

        return ['guardado' => true] + $this->ficha($c);
    }

    private function prepararFactura(array $in, string $chat): array
    {
        $moneda = strtoupper((string) ($in['moneda'] ?? 'COP'));
        $credito = (string) ($in['forma_pago'] ?? '1') === '2';
        $datos = Validator::make([
            'tipo' => '01',
            'contact_id' => (int) ($in['cliente_id'] ?? 0),
            'forma_pago' => $credito ? '2' : '1',
            'medio_pago' => (string) ($in['medio_pago'] ?? '47'),
            'moneda' => $moneda,
            'trm' => $moneda === 'COP' ? null : ($in['tasa'] ?? null),
            'vencimiento' => $in['vencimiento'] ?? ($credito ? now()->endOfMonth()->toDateString() : null),
            'nota' => $in['nota'] ?? null,
            'lineas' => array_map(fn ($l) => [
                'descripcion' => trim((string) ($l['descripcion'] ?? '')),
                'codigo' => $l['codigo'] ?? null,
                'unidad' => $l['unidad'] ?? '94',
                'cantidad' => $l['cantidad'] ?? 1,
                'precio' => $l['precio'] ?? null,
                'iva' => $l['iva'] ?? null,
            ], array_values((array) ($in['lineas'] ?? []))),
        ], Documents::reglas(), Documents::MENSAJES)->validate();

        if (Company::get()->regimen === '49' && collect($datos['lineas'])->contains(fn ($l) => $l['iva'] !== null)) {
            throw new RuntimeException('Deryan es no responsable de IVA: la factura no puede llevar IVA. Quita el IVA de las líneas.');
        }
        if (! Resolution::where('tipo', '01')->where('ambiente', Dian::ambiente())->exists()) {
            throw new RuntimeException('No hay resolución de facturación configurada para este ambiente; debe crearse en el panel.');
        }

        $id = Str::lower(Str::random(12));
        Cache::put("tg:borrador:$id", ['chat' => $chat, 'datos' => $datos], self::TTL_BORRADOR);
        $this->borrador = $id;

        $cliente = Contact::find($datos['contact_id']);
        $t = Document::totales($datos['lineas'], $moneda === 'COP' ? 1.0 : (float) $datos['trm']);

        return array_filter([
            'borrador' => $id,
            'cliente' => $cliente->nombre,
            'total_cop' => $t['total'],
            'total_moneda' => $t['total_moneda'] ? "$moneda {$t['total_moneda']}" : null,
            'advertencia' => $cliente->email ? null : 'El cliente no tiene correo: la factura no se le podrá enviar por email.',
            'siguiente' => 'Deryan ya ve el resumen con los botones Emitir y enviar / Cancelar. No repitas el detalle; confírmalo en una frase.',
        ]);
    }

    /** Código DANE a partir del nombre del municipio (sin importar tildes). */
    private function municipio(string $nombre, string $departamento): string
    {
        if (preg_match('/^\d{5}$/', $nombre) && isset(Catalog::municipios()[$nombre])) {
            return $nombre;
        }
        if (trim($nombre) === '') {
            throw new RuntimeException('Falta el municipio del cliente colombiano.');
        }
        $n = self::norm($nombre);
        $d = self::norm($departamento);
        $opciones = collect(Catalog::municipios())->filter(fn ($m) => self::norm($m['m']) === $n || ($n === 'BOGOTA' && str_starts_with(self::norm($m['m']), 'BOGOTA')));
        if ($d !== '' && $opciones->count() > 1) {
            $opciones = $opciones->filter(fn ($m) => str_starts_with(self::norm($m['d']), $d));
        }

        return match ($opciones->count()) {
            1 => (string) $opciones->keys()->first(),
            0 => throw new RuntimeException("No encontré el municipio \"$nombre\". Revisa el nombre."),
            default => throw new RuntimeException("Hay varios municipios llamados \"$nombre\" (".$opciones->map(fn ($m) => $m['d'])->implode(', ').'); indica el departamento.'),
        };
    }

    private function ficha(Contact $c): array
    {
        return array_filter([
            'id' => $c->id,
            'nombre' => $c->nombre,
            'alias' => $c->alias,
            'documento' => (Catalog::IDENTIFICACION[$c->tipo_documento] ?? $c->tipo_documento).' '.$c->numero.($c->dv ? "-{$c->dv}" : ''),
            'persona' => $c->tipo_persona === '1' ? 'jurídica' : 'natural',
            'pais' => Catalog::PAISES[$c->pais] ?? $c->pais,
            'ciudad' => $c->pais === 'CO' ? (Catalog::municipio((string) $c->municipio)['m'] ?? null) : $c->ciudad,
            'email' => $c->email,
            'facturas_emitidas' => $c->documents_count ?? null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    private function texto(array $bloques): string
    {
        return trim(implode("\n", array_map(fn ($b) => $b['text'], array_filter($bloques, fn ($b) => ($b['type'] ?? '') === 'text'))));
    }

    /** Recorta por el principio sin partir un intercambio: el historial siempre empieza con un mensaje de texto del usuario. */
    private function recortar(array $hist): array
    {
        while ($hist && (count($hist) > self::HISTORIAL || ! ($hist[0]['role'] === 'user' && is_string($hist[0]['content'])))) {
            array_shift($hist);
        }

        return $hist;
    }

    private static function norm(string $s, string $espacio = ''): string
    {
        return trim(preg_replace('/[^A-Z0-9]+/', $espacio, strtoupper(Str::ascii($s))));
    }

    public static function herramientas(): array
    {
        $vacio = ['type' => 'object', 'properties' => new \stdClass];

        return [
            [
                'name' => 'buscar_clientes',
                'description' => 'Busca clientes guardados por nombre, alias interno (no importan tildes ni mayúsculas) o número de documento. Devuelve hasta 10 coincidencias con su id.',
                'inputSchema' => ['type' => 'object', 'properties' => ['texto' => ['type' => 'string', 'description' => 'Nombre, alias o parte de ellos, o número de documento']], 'required' => ['texto']],
            ],
            [
                'name' => 'crear_cliente',
                'description' => 'Crea un cliente. Si ya existe uno con el mismo tipo y número de documento, devuelve el existente sin duplicarlo.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'tipo_documento' => ['type' => 'string', 'enum' => array_map('strval', array_keys(Catalog::IDENTIFICACION))],
                        'numero' => ['type' => 'string', 'description' => 'Número de documento; si es NIT, sin dígito de verificación'],
                        'nombre' => ['type' => 'string', 'description' => 'Nombre completo o razón social'],
                        'alias' => ['type' => 'string', 'description' => 'Opcional: alias interno con que Deryan lo identifica (no sale en la factura)'],
                        'tipo_persona' => ['type' => 'string', 'enum' => ['1', '2'], 'description' => '1 jurídica (empresa), 2 natural'],
                        'regimen' => ['type' => 'string', 'enum' => ['48', '49'], 'description' => '48 responsable de IVA, 49 no responsable (por defecto)'],
                        'pais' => ['type' => 'string', 'enum' => array_map('strval', array_keys(Catalog::PAISES)), 'description' => 'Código ISO de 2 letras'],
                        'municipio' => ['type' => 'string', 'description' => 'Solo Colombia: nombre del municipio, p. ej. Bucaramanga'],
                        'departamento' => ['type' => 'string', 'description' => 'Solo Colombia, si el municipio es ambiguo'],
                        'ciudad' => ['type' => 'string', 'description' => 'Solo exterior: ciudad'],
                        'direccion' => ['type' => 'string'],
                        'telefono' => ['type' => 'string'],
                        'email' => ['type' => 'string'],
                    ],
                    'required' => ['tipo_documento', 'numero', 'nombre', 'tipo_persona', 'pais'],
                ],
            ],
            [
                'name' => 'poner_alias',
                'description' => 'Guarda el alias interno de un cliente existente (p. ej. el nombre del proyecto o como Deryan le dice). Reemplaza el anterior; varios alias van separados por coma. Vacío lo borra. Nunca sale en la factura.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => ['cliente_id' => ['type' => 'integer'], 'alias' => ['type' => 'string']],
                    'required' => ['cliente_id', 'alias'],
                ],
            ],
            [
                'name' => 'por_cobrar',
                'description' => 'Facturas aceptadas que aún no le han pagado a Deryan, con su saldo en pesos (y el valor en la moneda pactada).',
                'inputSchema' => $vacio,
            ],
            [
                'name' => 'registrar_pago',
                'description' => 'Registra el día en que Deryan recibió el pago de una factura (puede ser anterior a la factura) o, con pagada=false, la deja por cobrar. Los reportes cuentan el ingreso en el mes del pago.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'numero' => ['type' => 'string', 'description' => 'Número completo, p. ej. M2925'],
                        'pagada' => ['type' => 'boolean', 'description' => 'true si ya le pagaron (por defecto); false para dejarla por cobrar'],
                        'fecha' => ['type' => 'string', 'description' => 'YYYY-MM-DD en que recibió el dinero; por defecto hoy'],
                    ],
                    'required' => ['numero'],
                ],
            ],
            [
                'name' => 'listar_productos',
                'description' => 'Lista los productos y servicios guardados, con precio en pesos.',
                'inputSchema' => $vacio,
            ],
            [
                'name' => 'consultar_trm',
                'description' => 'TRM oficial vigente (pesos colombianos por 1 dólar) según la Superintendencia Financiera.',
                'inputSchema' => $vacio,
            ],
            [
                'name' => 'preparar_factura',
                'description' => 'Prepara el borrador de una factura electrónica de venta. No la emite: el sistema le muestra a Deryan un resumen con botones para emitirla (DIAN y correo al cliente) o cancelarla.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'cliente_id' => ['type' => 'integer'],
                        'lineas' => [
                            'type' => 'array',
                            'minItems' => 1,
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'descripcion' => ['type' => 'string'],
                                    'cantidad' => ['type' => 'number'],
                                    'precio' => ['type' => 'number', 'description' => 'Precio unitario en la moneda de la factura'],
                                    'unidad' => ['type' => 'string', 'enum' => array_map('strval', array_keys(Catalog::UNIDADES)), 'description' => 'Por defecto 94. '.collect(Catalog::UNIDADES)->map(fn ($n, $c) => "$c $n")->implode(', ')],
                                    'codigo' => ['type' => 'string'],
                                ],
                                'required' => ['descripcion', 'cantidad', 'precio'],
                            ],
                        ],
                        'moneda' => ['type' => 'string', 'enum' => array_map('strval', array_keys(Catalog::MONEDAS)), 'description' => 'COP por defecto'],
                        'tasa' => ['type' => 'number', 'description' => 'Pesos por 1 unidad de la moneda. Obligatoria si la moneda no es COP'],
                        'forma_pago' => ['type' => 'string', 'enum' => ['1', '2'], 'description' => '1 contado (por defecto), 2 crédito'],
                        'medio_pago' => ['type' => 'string', 'enum' => array_map('strval', array_keys(Catalog::MEDIOS_PAGO)), 'description' => '47 transferencia (por defecto), 10 efectivo, 48 tarjeta crédito, 49 débito'],
                        'vencimiento' => ['type' => 'string', 'description' => 'AAAA-MM-DD. Si es a crédito y no se indica, el último día del mes'],
                        'nota' => ['type' => 'string', 'description' => 'Observaciones que verá el cliente'],
                    ],
                    'required' => ['cliente_id', 'lineas'],
                ],
            ],
        ];
    }
}
