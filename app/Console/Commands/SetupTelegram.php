<?php

namespace App\Console\Commands;

use App\Support\Settings;
use App\Telegram\TelegramBot;
use App\Telegram\TelegramClient;
use App\Telegram\TelegramException;
use Illuminate\Console\Command;

/** Se corre una vez, después de cargar TELEGRAM_BOT_TOKEN (y de nuevo si cambian el token o la URL). */
class SetupTelegram extends Command
{
    private const COMMANDS = [
        'jugar' => 'El juego de hoy',
        'extra' => 'El juego extra de hoy, solo en Telegram',
        'tateti' => 'Tateti 1 vs 1 con un amigo',
        'minas' => 'Buscaminas 1 vs 1 con un amigo',
        'ranking' => 'El top del día',
        'semana' => 'El top de la semana',
        'ranking_telegram' => 'El ranking de los juegos de Telegram',
        'ligas' => 'Tus ligas con amigos',
        'racha' => 'Tus días seguidos',
        'reglas' => 'Cómo se juega el de hoy',
        'invitar' => 'Tu link para invitar',
        'menu' => 'Salir de la partida (la retomás después)',
        'ayuda' => 'Todos los comandos',
    ];

    protected $signature = 'telegram:setup';

    protected $description = 'Conecta el bot de Telegram: registra el webhook y los comandos';

    public function handle(TelegramClient $telegram, Settings $settings): int
    {
        if (! TelegramBot::hasToken()) {
            $this->error('Falta TELEGRAM_BOT_TOKEN en el .env (si ya lo cargaste, corré php artisan config:cache).');

            return self::FAILURE;
        }

        $url = rtrim((string) config('app.url'), '/').'/webhook/telegram';
        if (! str_starts_with($url, 'https://')) {
            $this->error('Telegram exige HTTPS y APP_URL es '.config('app.url').'.');

            return self::FAILURE;
        }

        try {
            $username = (string) $telegram->call('getMe')['username'];
            $telegram->call('setWebhook', [
                'url' => $url,
                'secret_token' => TelegramBot::webhookSecret(),
                'allowed_updates' => ['message', 'callback_query'],
                'max_connections' => 10, // hosting compartido
            ]);
            $telegram->call('setMyCommands', ['commands' => array_map(
                fn ($command, $description) => compact('command', 'description'),
                array_keys(self::COMMANDS), self::COMMANDS,
            )]);
        } catch (TelegramException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $settings->set('telegram_bot_username', $username);
        $this->info("Listo: @$username está conectado. Probalo en https://t.me/$username");

        return self::SUCCESS;
    }
}
