<?php

namespace App\Telegram;

use App\Dian\Catalog;
use App\Dian\Dian;
use App\Dian\Documents;
use App\Models\Contact;
use App\Models\Document;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/** Recibe los updates de Telegram. Solo el botón "Emitir y enviar" crea y envía facturas a la DIAN. */
class Bot
{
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
        if (! self::autorizado($chat)) {
            Log::info("Telegram: chat no autorizado $chat");
            Telegram::enviar($chat, "Este bot es privado.\nTu chat id es <code>$chat</code>.");

            return;
        }

        $texto = trim($msg['text']);
        if (in_array($texto, ['/start', '/ayuda'], true)) {
            Telegram::enviar($chat, "Escríbeme lo que necesitas, por ejemplo:\n\n<i>Créame el cliente Tiendas Aura SAS, NIT 901234567, Bucaramanga, facturas@aura.co</i>\n\n<i>Factúrale a Henry Díaz 200 dólares por ajustes de gestorpro</i>\n\nAntes de emitir te muestro el resumen y nada llega a la DIAN hasta que pulses <b>Emitir y enviar</b>.\n/nuevo empieza una conversación desde cero.");

            return;
        }
        if ($texto === '/nuevo') {
            $this->asistente->olvidar($chat);
            Telegram::enviar($chat, 'Listo, empezamos de cero.');

            return;
        }

        Telegram::escribiendo($chat);
        $r = $this->asistente->responder($chat, $texto);
        if ($r['texto'] !== '') {
            Telegram::enviar($chat, Telegram::e($r['texto']));
        }
        if ($r['borrador']) {
            $this->mostrarBorrador($chat, $r['borrador']);
        }
    }

    public static function autorizado(string $chat): bool
    {
        return in_array($chat, config('services.telegram.chats'), true);
    }

    /** Resumen armado por el sistema (no por Claude) a partir del borrador validado. */
    private function mostrarBorrador(string $chat, string $id): void
    {
        $d = Cache::get("tg:borrador:$id")['datos'] ?? null;
        if (! $d) {
            return;
        }
        $c = Contact::findOrFail($d['contact_id']);
        $m = $d['moneda'];
        $ext = $m !== 'COP';
        $t = Document::totales($d['lineas'], $ext ? (float) $d['trm'] : 1.0);
        $e = fn ($s) => Telegram::e($s);

        $lineas = '';
        foreach ($t['lineas'] as $i => $l) {
            $lineas .= ($i + 1).'. '.$e($l['descripcion']).' — '.self::num($l['cantidad']).' × '.self::dinero($ext ? $l['precio_moneda'] : $l['precio'], $m).' = '.self::dinero($ext ? $l['subtotal_moneda'] : $l['subtotal'], $m)."\n";
        }
        $prod = Dian::ambiente() === 'produccion';

        $html = "<b>Factura electrónica · borrador</b>\n\n"
            ."<b>Cliente:</b> {$e($c->nombre)}\n"
            .$e(Catalog::IDENTIFICACION[$c->tipo_documento] ?? $c->tipo_documento).' '.$e($c->numero).($c->dv ? "-{$c->dv}" : '').' · '.$e(Catalog::PAISES[$c->pais] ?? $c->pais)."\n"
            .'<b>Correo:</b> '.($c->email ? $e($c->email) : 'sin correo: no se le podrá enviar')."\n\n"
            .$lineas."\n"
            .($ext
                ? '<b>Total:</b> '.self::dinero($t['total_moneda'], $m).' × '.self::num($d['trm'], 2).' = <b>'.self::dinero($t['total'], 'COP')."</b>\n"
                : '<b>Total:</b> <b>'.self::dinero($t['total'], 'COP')."</b>\n")
            .'<b>Pago:</b> '.($d['forma_pago'] === '2' ? 'crédito' : 'contado').' · '.$e(Catalog::MEDIOS_PAGO[$d['medio_pago']] ?? $d['medio_pago']).($d['vencimiento'] ? ' · vence '.$e($d['vencimiento']) : '')."\n"
            .($d['nota'] ? '<b>Nota:</b> '.$e($d['nota'])."\n" : '')
            ."\n".($prod ? 'Al emitirla queda con validez fiscal ante la DIAN y se envía al correo del cliente.' : 'Ambiente de pruebas: no tiene validez fiscal.');

        Telegram::enviar($chat, $html, [[
            ['text' => 'Emitir y enviar', 'callback_data' => "emitir:$id"],
            ['text' => 'Cancelar', 'callback_data' => "cancelar:$id"],
        ]]);
    }

    private function boton(array $cb): void
    {
        $chat = (string) ($cb['message']['chat']['id'] ?? '');
        Telegram::api('answerCallbackQuery', ['callback_query_id' => $cb['id'] ?? '']);
        if (! self::autorizado($chat)) {
            return;
        }
        [$accion, $id] = array_pad(explode(':', (string) ($cb['data'] ?? ''), 2), 2, '');
        Telegram::api('editMessageReplyMarkup', ['chat_id' => $chat, 'message_id' => $cb['message']['message_id'] ?? 0, 'reply_markup' => ['inline_keyboard' => []]]);

        $borrador = Cache::get("tg:borrador:$id");
        if (! $borrador || $borrador['chat'] !== $chat) {
            Telegram::enviar($chat, 'Ese borrador ya no existe (vencen a los 30 minutos). Pídeme la factura de nuevo.');

            return;
        }
        if ($accion === 'cancelar') {
            Cache::forget("tg:borrador:$id");
            Telegram::enviar($chat, 'Cancelada. No se envió nada a la DIAN.');

            return;
        }
        if ($accion !== 'emitir') {
            return;
        }
        // Un borrador se emite una sola vez aunque se pulse el botón dos veces o Telegram reintente
        if (! Cache::add("tg:emitido:$id", true, 86400)) {
            Telegram::enviar($chat, 'Esa factura ya se emitió o se está emitiendo.');

            return;
        }
        Cache::forget("tg:borrador:$id");
        $this->emitir($chat, $borrador['datos']);
    }

    private function emitir(string $chat, array $datos): void
    {
        Telegram::enviar($chat, 'Firmando y enviando a la DIAN…');
        $e = fn ($s) => Telegram::e($s);

        try {
            $doc = Documents::crear($datos);
        } catch (\Throwable $ex) {
            Telegram::enviar($chat, 'No pude generar la factura: '.$e($ex->getMessage()));

            return;
        }
        $link = rtrim(config('app.url'), '/').'/documentos/'.$doc->id;

        try {
            Documents::enviar($doc);
        } catch (\Throwable $ex) {
            Log::error("Telegram: envío DIAN de {$doc->numero_completo}: ".$ex->getMessage());
            Telegram::enviar($chat, "<b>{$doc->numero_completo}</b> quedó firmada pero no se pudo enviar a la DIAN: ".$e($ex->getMessage())."\nReintenta desde el panel: $link");

            return;
        }
        $doc->refresh();

        if ($doc->estado === 'rechazado') {
            Telegram::enviar($chat, "La DIAN <b>rechazó</b> {$doc->numero_completo}:\n".$e($doc->dian_mensaje)."\n".$e(implode("\n", $doc->dian_errores ?? []))."\n\nCorrígela desde el panel: $link");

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
