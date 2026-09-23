<?php

namespace App\Console\Commands;

use App\Telegram\Telegram;
use Illuminate\Console\Command;

/** Registra el webhook del bot en Telegram (con su secreto) y los comandos del menú. */
class TelegramConfigurar extends Command
{
    protected $signature = 'telegram:configurar';

    protected $description = 'Conecta el bot de Telegram con este servidor';

    public function handle(): int
    {
        if (! config('services.telegram.token') || ! config('services.telegram.secret')) {
            $this->error('Faltan TELEGRAM_BOT_TOKEN y/o TELEGRAM_WEBHOOK_SECRET en el .env');

            return 1;
        }
        $yo = Telegram::api('getMe');
        if (! ($yo['ok'] ?? false)) {
            $this->error('Telegram rechazó el token: '.json_encode($yo));

            return 1;
        }
        $url = rtrim(config('app.url'), '/').'/api/telegram/webhook';
        $r = Telegram::api('setWebhook', [
            'url' => $url,
            'secret_token' => config('services.telegram.secret'),
            'allowed_updates' => ['message', 'callback_query'],
            'drop_pending_updates' => true,
            'max_connections' => 5,
        ]);
        if (! ($r['ok'] ?? false)) {
            $this->error('No se pudo registrar el webhook: '.json_encode($r));

            return 1;
        }
        Telegram::api('setMyCommands', ['commands' => [
            ['command' => 'nuevo', 'description' => 'Empezar una conversación nueva'],
            ['command' => 'ayuda', 'description' => 'Qué puedo hacer'],
        ]]);

        $info = Telegram::api('getWebhookInfo')['result'] ?? [];
        $this->info("Bot @{$yo['result']['username']} conectado a $url");
        $this->line('Pendientes: '.($info['pending_update_count'] ?? 0).' · último error: '.($info['last_error_message'] ?? 'ninguno'));
        if (! config('services.telegram.chats')) {
            $this->warn('Nadie está autorizado todavía: escríbele /start al bot y pon tu chat id en TELEGRAM_ALLOWED_CHATS.');
        }

        return 0;
    }
}
