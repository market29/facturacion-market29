<?php

namespace App\Telegram;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Cliente mínimo de la Bot API de Telegram.
 * Nunca lanza excepciones (un fallo de Telegram no debe cortar una emisión a medias) y nunca deja el token en un log.
 */
class Telegram
{
    const LIMITE = 3900; // Telegram admite 4096 caracteres por mensaje

    public static function api(string $metodo, array $params = []): array
    {
        return self::llamar($metodo, fn (PendingRequest $h, string $url) => $h->post($url, $params));
    }

    /** Envía HTML ya escapado y de tamaño controlado por quien llama. $botones: filas de [text, callback_data]. */
    public static function enviar(string $chat, string $html, ?array $botones = null): array
    {
        $params = ['chat_id' => $chat, 'text' => $html, 'parse_mode' => 'HTML', 'link_preview_options' => ['is_disabled' => true]];
        if ($botones) {
            $params['reply_markup'] = ['inline_keyboard' => $botones];
        }

        return self::api('sendMessage', $params);
    }

    /** Texto plano de cualquier largo: se escapa y se parte en varios mensajes en vez de recortarse. */
    public static function texto(string $chat, string $plano): void
    {
        foreach (self::trozos($plano, 3000) as $t) {
            self::enviar($chat, self::e($t));
        }
    }

    public static function documento(string $chat, string $contenido, string $nombre, string $caption = ''): array
    {
        return self::llamar('sendDocument', fn (PendingRequest $h, string $url) => $h->timeout(60)->attach('document', $contenido, $nombre)->post($url, ['chat_id' => $chat, 'caption' => $caption]));
    }

    public static function quitarBotones(string $chat, int $mensaje): void
    {
        self::api('editMessageReplyMarkup', ['chat_id' => $chat, 'message_id' => $mensaje, 'reply_markup' => ['inline_keyboard' => []]]);
    }

    public static function escribiendo(string $chat): void
    {
        self::api('sendChatAction', ['chat_id' => $chat, 'action' => 'typing']);
    }

    public static function e(?string $texto): string
    {
        return htmlspecialchars((string) $texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Quita el token de cualquier texto (los errores de conexión incluyen la URL, que lleva el token). */
    public static function censurar(string $texto): string
    {
        $token = (string) config('services.telegram.token');

        return $token === '' ? $texto : str_replace($token, '***', $texto);
    }

    /** Parte texto plano en trozos de hasta $max caracteres, preferiblemente en saltos de línea. */
    public static function trozos(string $texto, int $max): array
    {
        $trozos = [];
        while (mb_strlen($texto) > $max) {
            $corte = mb_strrpos(mb_substr($texto, 0, $max), "\n") ?: $max;
            $trozos[] = mb_substr($texto, 0, $corte);
            $texto = ltrim(mb_substr($texto, $corte), "\n");
        }

        return $texto === '' ? $trozos : [...$trozos, $texto];
    }

    private static function llamar(string $metodo, \Closure $enviar): array
    {
        try {
            $r = $enviar(Http::timeout(30), 'https://api.telegram.org/bot'.config('services.telegram.token')."/$metodo")->json() ?? [];
        } catch (\Throwable $e) {
            $r = ['ok' => false, 'description' => self::censurar($e->getMessage())];
        }
        if (! ($r['ok'] ?? false)) {
            Log::warning("Telegram $metodo falló: ".self::censurar((string) ($r['description'] ?? json_encode($r))));
        }

        return $r;
    }
}
