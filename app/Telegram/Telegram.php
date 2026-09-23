<?php

namespace App\Telegram;

use Illuminate\Support\Facades\Http;

/** Cliente mínimo de la Bot API de Telegram. */
class Telegram
{
    public static function api(string $metodo, array $params = []): array
    {
        $r = Http::timeout(30)->post('https://api.telegram.org/bot'.config('services.telegram.token')."/$metodo", $params);

        return $r->json() ?? [];
    }

    /** Envía HTML (el llamador escapa con e()). $botones: filas de [text, callback_data]. */
    public static function enviar(string $chat, string $html, ?array $botones = null): array
    {
        $params = ['chat_id' => $chat, 'text' => mb_substr($html, 0, 4000), 'parse_mode' => 'HTML', 'link_preview_options' => ['is_disabled' => true]];
        if ($botones) {
            $params['reply_markup'] = ['inline_keyboard' => $botones];
        }

        return self::api('sendMessage', $params);
    }

    public static function documento(string $chat, string $contenido, string $nombre, string $caption = ''): array
    {
        return Http::timeout(60)
            ->attach('document', $contenido, $nombre)
            ->post('https://api.telegram.org/bot'.config('services.telegram.token').'/sendDocument', ['chat_id' => $chat, 'caption' => $caption])
            ->json() ?? [];
    }

    public static function escribiendo(string $chat): void
    {
        self::api('sendChatAction', ['chat_id' => $chat, 'action' => 'typing']);
    }

    public static function e(?string $texto): string
    {
        return htmlspecialchars((string) $texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
