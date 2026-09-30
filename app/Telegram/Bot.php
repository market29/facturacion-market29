<?php

namespace App\Telegram;

use App\Dian\Catalog;
use App\Dian\Dian;
use App\Dian\Documents;
use App\Dian\YaProcesada;
use App\Models\Contact;
use App\Models\Document;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Recibe los updates de Telegram. Solo el botón "Emitir y enviar" del borrador vigente crea facturas; "Reintentar envío" reenvía una ya firmada y "Descartar" borra una rechazada.
 */
class Bot
{
    const TTL_ACTIVO = 1800; // igual que el borrador

    public function __construct(private Asistente $asistente) {}

    public function manejar(array $update): void
    {
        if ($cb = $update['callback_query'] ?? null) {
            $this->boton($cb);

            return;
        }

        $msg = $update['message'] ?? null;
        if (! $msg || ! isset($msg['text'], $msg['chat']['id'])) {
            return;
        }
        $chat = (string) $msg['chat']['id'];
        if (! self::autorizado($chat, $msg['chat']['type'] ?? '')) {
            Log::warning("Telegram: chat no autorizado $chat (".($msg['chat']['type'] ?? '?').')');
            if (($msg['chat']['type'] ?? '') === 'private') {
                Telegram::enviar($chat, "Este bot es privado.\nTu chat id es <code>$chat</code>.");
            }

            return;
        }

        $texto = trim($msg['text']);
        if (in_array($texto, ['/start', '/ayuda'], true)) {
            Telegram::enviar($chat, "Escríbeme lo que necesitas, por ejemplo:\n\n<i>Créame el cliente Tiendas Aura SAS, NIT 901234567, Bucaramanga, facturas@aura.co</i>\n\n<i>Factúrale a Henry Díaz 200 dólares por ajustes de gestorpro</i>\n\nAntes de emitir te muestro el resumen y nada llega a la DIAN hasta que pulses <b>Emitir y enviar</b>.\n/nuevo empieza una conversación desde cero.");

            return;
        }

        // Un mensaje a la vez por chat: dos en paralelo se pisarían el historial
        try {
            Cache::lock("tg:chat:$chat", 300)->block(90, fn () => $this->conversar($chat, $texto));
        } catch (LockTimeoutException) {
            Telegram::enviar($chat, 'Sigo trabajando en tu mensaje anterior. Escríbeme de nuevo cuando te responda.');
        }
    }

    /** Solo chats privados de la lista: en un chat privado el id del chat es el de la persona. */
    public static function autorizado(string $chat, string $tipo = 'private'): bool
    {
        return $tipo === 'private' && in_array($chat, config('services.telegram.chats'), true);
    }

    private function conversar(string $chat, string $texto): void
    {
        if ($texto === '/nuevo') {
            $this->asistente->olvidar($chat);
            $this->anularActivo($chat);
            Telegram::enviar($chat, 'Listo, empezamos de cero.');

            return;
        }

        Telegram::escribiendo($chat);
        $r = $this->asistente->responder($chat, $texto);
        if ($r['texto'] !== '') {
            Telegram::texto($chat, $r['texto']);
        }
        if ($r['borrador']) {
            $this->mostrarBorrador($chat, $r['borrador']);
        }
    }

    /** Resumen armado por el sistema (no por Claude) a partir del borrador validado. Deja vigente solo este borrador. */
    private function mostrarBorrador(string $chat, string $id): void
    {
        $d = Cache::get("tg:borrador:$id")['datos'] ?? null;
        if (! $d) {
            return;
        }
        $this->anularActivo($chat);

        $c = Contact::findOrFail($d['contact_id']);
        $m = $d['moneda'];
        $ext = $m !== 'COP';
        $t = Document::totales($d['lineas'], $ext ? (float) $d['trm'] : 1.0);
        $e = fn ($s) => Telegram::e($s);

        $partes = [
            "<b>Factura electrónica · borrador</b>\n\n<b>Cliente:</b> {$e($c->nombre)}\n"
            .$e(Catalog::IDENTIFICACION[$c->tipo_documento] ?? $c->tipo_documento).' '.$e($c->numero).($c->dv ? "-{$c->dv}" : '').' · '.$e(Catalog::PAISES[$c->pais] ?? $c->pais)."\n"
            .'<b>Correo:</b> '.($c->email ? $e($c->email) : 'sin correo: no se le podrá enviar')."\n",
        ];
        foreach ($t['lineas'] as $i => $l) {
            $partes[] = ($i + 1).'. '.$e($l['descripcion']).' — '.self::num($l['cantidad']).' × '.self::dinero($ext ? $l['precio_moneda'] : $l['precio'], $m).' = '.self::dinero($ext ? $l['subtotal_moneda'] : $l['subtotal'], $m);
        }
        foreach (Telegram::trozos((string) $d['nota'], 1500) as $i => $trozo) {
            $partes[] = ($i === 0 ? '<b>Nota:</b> ' : '').$e($trozo);
        }
        // El total, las condiciones y los botones van siempre juntos en el último mensaje
        $pie = "\n".($ext
                ? '<b>Total:</b> '.self::dinero($t['total_moneda'], $m).' × '.self::num($d['trm'], 2).' = <b>'.self::dinero($t['total'], 'COP')."</b>\n"
                : '<b>Total:</b> <b>'.self::dinero($t['total'], 'COP')."</b>\n")
            .'<b>Pago:</b> '.($d['forma_pago'] === '2' ? 'crédito' : 'contado').' · '.$e(Catalog::MEDIOS_PAGO[$d['medio_pago']] ?? $d['medio_pago']).($d['vencimiento'] ? ' · vence '.$e($d['vencimiento']) : '')."\n"
            .(count($t['lineas']) > 1 ? count($t['lineas'])." líneas\n" : '')
            ."\n".(Dian::ambiente() === 'produccion' ? 'Al emitirla queda con validez fiscal ante la DIAN y se envía al correo del cliente.' : 'Ambiente de pruebas: no tiene validez fiscal.');

        $mensajes = [''];
        foreach ($partes as $p) {
            $i = array_key_last($mensajes);
            if ($mensajes[$i] !== '' && strlen($mensajes[$i]) + strlen($p) + 1 > Telegram::LIMITE) {
                $mensajes[] = '';
                $i++;
            }
            $mensajes[$i] .= ($mensajes[$i] === '' ? '' : "\n").$p;
        }
        if (strlen(end($mensajes)) + strlen($pie) > Telegram::LIMITE) {
            $mensajes[] = '';
        }
        $mensajes[array_key_last($mensajes)] .= $pie;

        foreach ($mensajes as $i => $html) {
            if ($i < count($mensajes) - 1) {
                Telegram::enviar($chat, $html);
            }
        }
        $r = Telegram::enviar($chat, end($mensajes), [[
            ['text' => 'Emitir y enviar', 'callback_data' => "emitir:$id"],
            ['text' => 'Cancelar', 'callback_data' => "cancelar:$id"],
        ]]);
        if (! ($r['ok'] ?? false)) {
            Cache::forget("tg:borrador:$id");
            Telegram::enviar($chat, 'No pude mostrarte el resumen de la factura, así que la descarté. Pídemela de nuevo.');

            return;
        }
        Cache::put("tg:activo:$chat", ['id' => $id, 'mensaje' => $r['result']['message_id'] ?? 0], self::TTL_ACTIVO);
    }

    /** Invalida el borrador vigente del chat y le quita los botones a su mensaje. */
    private function anularActivo(string $chat): void
    {
        $activo = Cache::pull("tg:activo:$chat");
        if ($activo) {
            Cache::forget("tg:borrador:{$activo['id']}");
            Telegram::quitarBotones($chat, (int) $activo['mensaje']);
        }
    }

    private function boton(array $cb): void
    {
        $chat = (string) ($cb['message']['chat']['id'] ?? '');
        Telegram::api('answerCallbackQuery', ['callback_query_id' => $cb['id'] ?? '']);
        if (! self::autorizado($chat, $cb['message']['chat']['type'] ?? '')) {
            return;
        }
        [$accion, $id] = array_pad(explode(':', (string) ($cb['data'] ?? ''), 2), 2, '');
        Telegram::quitarBotones($chat, (int) ($cb['message']['message_id'] ?? 0));

        if ($accion === 'reenviar') {
            $this->reenviar($chat, (int) $id);

            return;
        }
        if ($accion === 'descartar') {
            $this->descartar($chat, (int) $id);

            return;
        }

        $borrador = Cache::get("tg:borrador:$id");
        $vigente = (Cache::get("tg:activo:$chat")['id'] ?? null) === $id;
        if (! $borrador || ! $vigente || $borrador['chat'] !== $chat) {
            Telegram::enviar($chat, 'Ese borrador ya no está vigente (lo reemplazó uno más reciente o pasaron 30 minutos). No se emitió nada.');

            return;
        }
        if (! in_array($accion, ['emitir', 'cancelar'], true)) {
            return;
        }
        // Emitir y Cancelar comparten candado: la primera pulsación decide y el mensaje siempre dice la verdad
        if (! Cache::add("tg:decidido:$id", $accion, 86400)) {
            Telegram::enviar($chat, Cache::get("tg:decidido:$id") === 'cancelar'
                ? 'Ese borrador ya se canceló. No se emitió nada.'
                : 'Esa factura ya se emitió o se está emitiendo.');

            return;
        }
        if ($accion === 'cancelar') {
            $this->anularActivo($chat);
            Telegram::enviar($chat, 'Cancelada. No se envió nada a la DIAN.');

            return;
        }
        $this->emitir($chat, $id, $borrador['datos']);
    }

    private function emitir(string $chat, string $id, array $datos): void
    {
        Telegram::enviar($chat, 'Firmando y enviando a la DIAN…');
        $e = fn ($s) => Telegram::e(mb_substr((string) $s, 0, 1500));

        try {
            $doc = Documents::crear($datos);
        } catch (\Throwable $ex) {
            // No se creó nada (crear es atómico): se libera el candado para poder reintentar con el mismo botón
            Cache::forget("tg:decidido:$id");
            Telegram::enviar($chat, 'No pude generar la factura: '.$e($ex->getMessage()), [[['text' => 'Reintentar', 'callback_data' => "emitir:$id"]]]);

            return;
        }
        $this->anularActivo($chat);
        $this->enviarYAvisar($chat, $doc);
    }

    /** Reintento de una factura que quedó firmada sin llegar a la DIAN: la misma, sin crear otra. */
    private function reenviar(string $chat, int $docId): void
    {
        $doc = Document::find($docId);
        if (! $doc || $doc->estado !== 'firmado') {
            Telegram::enviar($chat, 'Esa factura ya no está pendiente de envío'.($doc ? " (está «{$doc->estado}»)." : '.'));

            return;
        }
        $candado = Cache::lock("tg:reenviar:$docId", 300);
        if (! $candado->get()) {
            Telegram::enviar($chat, "Ya estoy reenviando {$doc->numero_completo}.");

            return;
        }
        try {
            Telegram::enviar($chat, "Reenviando {$doc->numero_completo} a la DIAN…");
            $this->enviarYAvisar($chat, $doc);
        } finally {
            $candado->release();
        }
    }

    /** Borra una factura rechazada para volver a pedirla corregida (si era la última, el número se reutiliza). */
    private function descartar(string $chat, int $docId): void
    {
        $doc = Document::find($docId);
        if (! $doc || $doc->estado !== 'rechazado') {
            Telegram::enviar($chat, 'Esa factura ya no se puede descartar'.($doc ? " (está «{$doc->estado}»)." : '.'));

            return;
        }
        $numero = $doc->numero_completo;
        try {
            Documents::eliminar($doc);
        } catch (\Throwable $ex) {
            Telegram::enviar($chat, 'No pude descartarla: '.Telegram::e($ex->getMessage()));

            return;
        }
        Telegram::enviar($chat, "$numero descartada. Pídemela de nuevo con la corrección.");
    }

    private function enviarYAvisar(string $chat, Document $doc): void
    {
        $e = fn ($s) => Telegram::e(mb_substr((string) $s, 0, 1500));
        $link = rtrim(config('app.url'), '/').'/documentos/'.$doc->id;

        try {
            $this->enviarDian($doc);
        } catch (YaProcesada $ex) {
            Log::error("Telegram: envío DIAN de {$doc->numero_completo}: ".$ex->getMessage());
            Telegram::enviar($chat, "<b>{$doc->numero_completo}</b>: ".$e($ex->getMessage())."\n$link");

            return;
        } catch (\Throwable $ex) {
            Log::error("Telegram: envío DIAN de {$doc->numero_completo}: ".$ex->getMessage());
            Telegram::enviar($chat, "<b>{$doc->numero_completo}</b> quedó firmada pero no se pudo enviar a la DIAN: ".$e($ex->getMessage())
                ."\nNo se creó otra factura: cuando la DIAN responda, reintenta con el botón.",
                [[['text' => 'Reintentar envío', 'callback_data' => "reenviar:{$doc->id}"]]]);

            return;
        }
        $doc->refresh();

        if ($doc->estado === 'rechazado') {
            Telegram::enviar($chat, "La DIAN <b>rechazó</b> {$doc->numero_completo}:\n".$e($doc->dian_mensaje)."\n".$e(implode("\n", $doc->dian_errores ?? []))
                ."\n\nComo la DIAN no la validó, no cuenta: descártala y pídemela de nuevo corregida.",
                [[['text' => 'Descartar', 'callback_data' => "descartar:{$doc->id}"]]]);

            return;
        }
        if ($doc->estado !== 'aceptado') {
            Telegram::enviar($chat, "{$doc->numero_completo} quedó en estado «{$doc->estado}». Revísala en el panel: $link");

            return;
        }

        $correo = 'el cliente no tiene correo: no se le envió';
        if ($doc->contact->email) {
            try {
                Documents::email($doc);
                $correo = 'enviada a '.$e($doc->contact->email);
            } catch (\Throwable $ex) {
                Log::error("Telegram: correo de {$doc->numero_completo}: ".$ex->getMessage());
                $correo = 'el correo falló ('.$e($ex->getMessage()).'); envíala desde el panel';
            }
        }

        Telegram::enviar($chat, "<b>{$doc->numero_completo} aceptada por la DIAN</b>\n"
            .$e($doc->contact->nombre).' · <b>'.self::dinero($doc->total, 'COP').'</b>'.($doc->moneda !== 'COP' ? ' ('.self::dinero($doc->total_moneda, $doc->moneda).')' : '')."\n"
            ."Correo: $correo\n"
            .'CUFE: <code>'.substr((string) $doc->cufe, 0, 16)."…</code>\n$link");

        try {
            Telegram::documento($chat, Documents::pdf($doc), "{$doc->numero_completo}.pdf");
        } catch (\Throwable $ex) {
            Log::warning("Telegram: PDF de {$doc->numero_completo}: ".$ex->getMessage());
        }
    }

    /** Único punto que habla con la DIAN (las pruebas lo sustituyen para no enviar nada real). */
    protected function enviarDian(Document $doc): void
    {
        Documents::enviar($doc);
    }

    private static function dinero(float|int|string|null $v, string $moneda): string
    {
        return ($moneda === 'COP' ? '$' : "$moneda ").number_format((float) $v, $moneda === 'COP' ? 0 : 2, ',', '.');
    }

    private static function num(float|int|string|null $v, int $decimales = 0): string
    {
        $v = (float) $v;

        return number_format($v, $decimales ?: (floor($v) == $v ? 0 : 2), ',', '.');
    }
}
