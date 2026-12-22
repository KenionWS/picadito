<?php

namespace App\Telegram;

use App\Bot\OutboundMessage;
use App\Bot\Stickers;

/** Pasa un mensaje del bot (escrito con el formato de WhatsApp) a un llamado de la Bot API de Telegram. */
class TelegramFormat
{
    /** @return array el método en 'method' y el resto de los parámetros */
    public static function payload(OutboundMessage $message, string $chatId): array
    {
        $rows = [...array_map(fn ($option) => [$option], $message->type === 'list' ? $message->rows : $message->buttons), ...$message->board];
        $keyboard = array_map(fn ($row) => array_map(fn ($o) => isset($o['url'])
            ? ['text' => $o['url_title'] ?? $o['title'], 'url' => $o['url']]
            : ['text' => $o['title'], 'callback_data' => $o['id']], $row), $rows);

        return array_filter(match ($message->type) {
            // Los stickers se mandan por URL: un media_id de WhatsApp no sirve acá.
            'sticker' => [
                'method' => 'sendSticker',
                'chat_id' => $chatId,
                'sticker' => str_starts_with((string) $message->stickerRef, 'http') ? $message->stickerRef : Stickers::previewUrl($message->sticker),
            ],
            'animation' => [
                'method' => 'sendAnimation',
                'chat_id' => $chatId,
                'animation' => $message->imageUrl,
                'caption' => self::html(mb_substr($message->body, 0, config('telegram.caption_limit'))),
                'parse_mode' => 'HTML',
                'reply_markup' => $keyboard ? ['inline_keyboard' => $keyboard] : null,
            ],
            'image' => [
                'method' => 'sendPhoto',
                'chat_id' => $chatId,
                'photo' => $message->imageUrl,
                'caption' => self::html(mb_substr($message->body, 0, config('telegram.caption_limit'))),
                'parse_mode' => 'HTML',
                'protect_content' => $message->protected ?: null,
                'reply_markup' => $keyboard ? ['inline_keyboard' => $keyboard] : null,
            ],
            default => [
                'method' => 'sendMessage',
                'chat_id' => $chatId,
                'text' => self::html(mb_substr($message->body, 0, config('telegram.text_limit'))),
                'parse_mode' => 'HTML',
                'link_preview_options' => ['is_disabled' => true],
                'reply_markup' => $keyboard ? ['inline_keyboard' => $keyboard] : null,
            ],
        }, fn ($v) => $v !== null && $v !== '');
    }

    /** El mismo mensaje sin formato, por si Telegram rechaza el HTML. */
    public static function plain(array $payload): array
    {
        unset($payload['parse_mode']);
        foreach (['text', 'caption'] as $field) {
            if (isset($payload[$field])) {
                $payload[$field] = html_entity_decode(strip_tags($payload[$field]), ENT_QUOTES | ENT_HTML5);
            }
        }

        return $payload;
    }

    /** Una animación que Telegram no pudo bajar: va el mismo texto, con su botón. */
    public static function withoutAnimation(array $params): array
    {
        $text = $params['caption'];
        unset($params['animation'], $params['caption']);

        return $params + ['text' => $text, 'link_preview_options' => ['is_disabled' => true]];
    }

    /** *negrita*, _cursiva_ y ~tachado~ → HTML, con las mismas reglas que la vista de Conversaciones. */
    public static function html(string $text): string
    {
        return preg_replace([
            '/(?<![\p{L}\p{N}_*])\*(\S(?:[^\n]*?\S)??)\*(?![\p{L}\p{N}_*])/u',
            '/(?<![\p{L}\p{N}_])_([^\s_](?:[^\n_]*[^\s_])?)_(?![\p{L}\p{N}_])/u',
            '/(?<![\p{L}\p{N}_~])~(\S(?:[^\n]*?\S)??)~(?![\p{L}\p{N}_~])/u',
        ], ['<b>$1</b>', '<i>$1</i>', '<s>$1</s>'], htmlspecialchars($text, ENT_NOQUOTES));
    }
}
