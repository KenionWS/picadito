<?php

namespace App\Telegram;

/**
 * Un update de Telegram ya interpretado. Solo interesan los mensajes y los botones de chats privados.
 * https://core.telegram.org/bots/api#update
 */
final class TelegramUpdate
{
    /** Abre directo el juego extra de hoy. */
    public const START_EXTRA = 'extra';

    /** Muestra las ligas. */
    public const START_LEAGUES = 'ligas';

    private const START_LEAGUE = 'l-';

    private const START_REFERRAL = 'j-';

    private const START_DUEL = 'd-';

    private const START_SOURCE = 'o-';

    private const START_LINK = 'u-';

    /** El link personal, según qué se abre al entrar. */
    private const START_LINKS = ['ranking' => 'r-', 'extra' => 'e-'];

    private function __construct(
        public readonly string $messageId,          // para no procesar dos veces el mismo update
        public readonly string $telegramId,
        public readonly ?string $profileName,
        public readonly string $type,               // text, button_reply o unsupported
        public readonly ?string $body,              // lo que se ve en Conversaciones
        public readonly string $input,              // lo que procesa el bot
        public readonly bool $command = false,      // /comando: no es una jugada aunque haya una partida abierta
        public readonly ?string $linkToken = null,  // viene del link personal
        public readonly ?string $callbackId = null,
        public readonly ?string $linkTo = null,     // qué abre ese link al entrar: ranking, extra o nada
        public readonly ?string $source = null,     // de dónde viene (Source::code)
    ) {}

    /** @param  ?int  $number  el desafío de hoy, si lo está retando con su resultado */
    public static function referralStart(string $code, ?int $number = null): string
    {
        return self::START_REFERRAL.$code.($number ? '-'.$number : '');
    }

    /** @param  ?string  $key  para seguir con el lugar que ya ocupaba en el navegador (Duel::seatKey) */
    public static function duelStart(string $code, ?string $key = null): string
    {
        return self::START_DUEL.$code.($key ? '-'.$key : '');
    }

    public static function sourceStart(string $code): string
    {
        return self::START_SOURCE.$code;
    }

    public static function leagueStart(string $code): string
    {
        return self::START_LEAGUE.$code;
    }

    /** @param  'ranking'|'extra'|null  $to */
    public static function linkStart(string $token, ?string $to = null): string
    {
        return (self::START_LINKS[$to] ?? self::START_LINK).$token;
    }

    public static function parse(array $update): ?self
    {
        $callback = $update['callback_query'] ?? null;
        $message = $callback['message'] ?? $update['message'] ?? null;
        $from = $callback['from'] ?? $message['from'] ?? null;

        if (! isset($update['update_id'], $from['id']) || ($message['chat']['type'] ?? null) !== 'private' || ($from['is_bot'] ?? false)) {
            return null;
        }

        $base = [
            'messageId' => 'tg.in.'.$update['update_id'],
            'telegramId' => (string) $from['id'],
            'profileName' => mb_substr(trim(($from['first_name'] ?? '').' '.($from['last_name'] ?? '')), 0, 100) ?: null,
        ];

        if ($callback) {
            $data = (string) ($callback['data'] ?? '');
            $buttons = array_merge([], ...($message['reply_markup']['inline_keyboard'] ?? []));
            $title = array_column($buttons, 'text', 'callback_data')[$data] ?? $data;

            if (preg_match('/^DUELO \w+ (\d+)$/', $data, $m)) {
                // Los tableros de los duelos se distinguen por su tamaño; el de 5 columnas es el teclado del Código secreto.
                $rows = array_filter($message['reply_markup']['inline_keyboard'] ?? [], fn ($row) => count($row) > 1); // sin el del zumbido
                $size = count($rows[0] ?? []) ?: 3;
                $icon = match (true) {
                    $size === 3 => '⭕ ', $size === 6 => '⚫ ', $size === 7 && count($rows) === 6 => '🔴 ', default => '💣 ',
                };
                $title = $size === 5 ? '🔐 '.$title : $icon.chr(65 + $m[1] % $size).(intdiv((int) $m[1], $size) + 1);
            }
            // Un toque en el tablero de un juego: en Conversaciones se entiende mejor la casilla que el dibujo.
            if (preg_match('/^(MINA|LUZ|PASO) \d+ (\d+)$/', $data, $m)) {
                [$icon, $size] = match ($m[1]) {
                    'MINA' => ['💣', MinesBoard::SIZE],
                    'LUZ' => ['💡', LightsBoard::SIZE],
                    'PASO' => ['👣', PathBoard::SIZE],
                };
                $title = $icon.' '.chr(65 + $m[2] % $size).(intdiv((int) $m[2], $size) + 1);
            }

            return new self(...$base, type: 'button_reply', body: $title, input: $data, callbackId: (string) $callback['id']);
        }

        if (! isset($message['text'])) {
            return new self(...$base, type: 'unsupported', body: null, input: '');
        }

        $text = (string) $message['text'];
        if (! preg_match('/^\/([a-z0-9_]+)(?:@\w+)?(?:\s+(.*))?$/is', trim($text), $m)) {
            return new self(...$base, type: 'text', body: $text, input: $text);
        }

        $name = mb_strtolower($m[1]);
        $argument = trim($m[2] ?? '');

        if ($name !== 'start') {
            $name = $name === 'help' ? 'ayuda' : str_replace('_', ' ', $name);

            // El nombre de una liga nueva queda como lo escribió.
            $input = trim($name.' '.$argument);
            $input = str_starts_with($name, 'liga') ? $input : mb_strtoupper($input);

            return new self(...$base, type: 'text', body: $text, input: $input, command: true);
        }

        $to = array_search(substr($argument, 0, 2), self::START_LINKS, true) ?: null;
        if ($to || str_starts_with($argument, self::START_LINK)) {
            return new self(...$base, type: 'text', body: '/start (link personal)', input: 'JUGAR', command: true,
                linkToken: substr($argument, 2), linkTo: $to);
        }
        if ($argument === self::START_EXTRA) {
            return new self(...$base, type: 'text', body: $text, input: 'EXTRA', command: true);
        }
        if ($argument === self::START_LEAGUES) {
            return new self(...$base, type: 'text', body: $text, input: 'LIGAS', command: true);
        }
        if (str_starts_with($argument, self::START_LEAGUE)) {
            return new self(...$base, type: 'text', body: $text, input: 'LIGA '.substr($argument, strlen(self::START_LEAGUE)), command: true);
        }
        if (str_starts_with($argument, self::START_DUEL)) {
            // La clave del lugar no queda a la vista en Conversaciones.
            return new self(...$base, type: 'text', body: '/start (duelo)', input: 'DUELO '.str_replace('-', ' ', substr($argument, strlen(self::START_DUEL))), command: true);
        }
        if ($argument === 'ranking') {
            return new self(...$base, type: 'text', body: $text, input: 'RANKING', command: true);
        }

        if (str_starts_with($argument, self::START_SOURCE)) {
            return new self(...$base, type: 'text', body: $text, input: 'JUGAR', command: true, source: substr($argument, strlen(self::START_SOURCE)));
        }

        $referral = str_starts_with($argument, self::START_REFERRAL) ? ' '.str_replace('-', ' ', substr($argument, strlen(self::START_REFERRAL))) : '';

        return new self(...$base, type: 'text', body: $text, input: 'JUGAR'.$referral, command: true);
    }
}
