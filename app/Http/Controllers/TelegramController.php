<?php

namespace App\Http\Controllers;

use App\Telegram\Bot;
use App\Telegram\Telegram;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/** Webhook de Telegram: responde de inmediato y procesa después de cerrar la respuesta. */
class TelegramController extends Controller
{
    public function __invoke(Request $r)
    {
        $secreto = (string) config('services.telegram.secret');
        abort_unless($secreto !== '' && hash_equals($secreto, (string) $r->header('X-Telegram-Bot-Api-Secret-Token')), 403);

        $update = $r->json()->all();
        $id = $update['update_id'] ?? null;

        // Telegram reintenta si no recibe respuesta a tiempo: cada update se procesa una sola vez
        if ($id !== null && Cache::add("tg:update:$id", true, 86400)) {
            $hecho = false; // la app acumula callbacks si atiende varias peticiones (tests, Octane): correr solo una vez
            app()->terminating(function () use ($update, &$hecho) {
                if ($hecho) {
                    return;
                }
                $hecho = true;
                ignore_user_abort(true);
                set_time_limit(300);
                try {
                    app(Bot::class)->manejar($update);
                } catch (\Throwable $e) {
                    $mensaje = Telegram::censurar($e->getMessage());
                    Log::error("Bot de Telegram: $mensaje", ['clase' => $e::class, 'en' => $e->getFile().':'.$e->getLine()]);
                    $chat = (string) ($update['message']['chat']['id'] ?? $update['callback_query']['message']['chat']['id'] ?? '');
                    $tipo = (string) ($update['message']['chat']['type'] ?? $update['callback_query']['message']['chat']['type'] ?? '');
                    if ($chat !== '' && Bot::autorizado($chat, $tipo)) {
                        Telegram::enviar($chat, 'Algo falló: '.Telegram::e(mb_substr($mensaje, 0, 1500))."\nSi se repite, escribe /nuevo.");
                    }
                }
            });
        }

        return response()->noContent();
    }
}
