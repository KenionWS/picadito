<?php

namespace App\Bot;

use InvalidArgumentException;

/**
 * Mensaje saliente independiente del transporte. El Sender lo convierte al formato de la Cloud API
 * y el simulador lo muestra tal cual.
 */
final class OutboundMessage
{
    /**
     * @param  'text'|'buttons'|'list'|'image'|'sticker'|'animation'|'board'|'template'  $type
     * @param  array<int,array{id:string,title:string,url?:string,url_title?:string}>  $buttons
     * @param  array<int,array{id:string,title:string,description?:string}>  $rows
     * @param  array<int,array<int,array{id?:string,title:string,url?:string}>>  $board  botones por fila
     */
    private function __construct(
        public readonly string $type,
        public readonly string $body,
        public readonly array $buttons = [],
        public readonly array $rows = [],
        public readonly ?string $listButton = null,
        public readonly ?string $imageUrl = null,
        public readonly ?string $sticker = null,
        public readonly ?string $stickerRef = null,
        public readonly bool $protected = false,
        public readonly array $board = [],
        public readonly ?array $template = null,
    ) {}

    public static function text(string $body): self
    {
        return new self('text', $body);
    }

    /** El mismo texto con un botón abajo que abre un link. Solo se ve en Telegram: en WhatsApp queda el texto. */
    public static function textWithLink(string $body, string $title, string $url, array $row = []): self
    {
        return new self('text', $body, board: [[['title' => $title, 'url' => $url]], ...($row ? [$row] : [])]);
    }

    /**
     * Animación con texto y, si hace falta, un botón que abre un link (solo Telegram): en WhatsApp sale el texto.
     *
     * @param  array<int,array{id:string,title:string}>  $row  otros botones, arriba de ese
     */
    public static function animation(string $url, string $caption, string $title = '', string $link = '', array $row = []): self
    {
        return new self('animation', $caption, imageUrl: $url, board: [...($row ? [$row] : []), ...($link !== '' ? [[['title' => $title, 'url' => $link]]] : [])]);
    }

    /**
     * @param  array<string,string>  $buttons  id => título (máximo 3, títulos de hasta 20 caracteres)
     * @param  array<string,array{title:string,url:string}>  $links  id => lo que abre ese botón en Telegram, en vez de contestar
     * @param  array<int,array{id:string,title:string}>  $telegramRow  otros botones, abajo de todo y solo en Telegram, que no tiene ese máximo
     */
    public static function buttons(string $body, array $buttons, array $links = [], array $telegramRow = []): self
    {
        $limits = config('whatsapp.limits');
        if (count($buttons) === 0 || count($buttons) > $limits['buttons']) {
            throw new InvalidArgumentException('Entre 1 y '.$limits['buttons'].' botones.');
        }

        $list = [];
        foreach ($buttons as $id => $title) {
            $list[] = ['id' => (string) $id, 'title' => mb_substr($title, 0, $limits['button_title'])]
                + (isset($links[$id]) ? ['url' => $links[$id]['url'], 'url_title' => $links[$id]['title']] : []);
        }

        return new self('buttons', mb_substr($body, 0, $limits['interactive_body']), $list, board: $telegramRow ? [$telegramRow] : []);
    }

    /** @param  array<int,array{id:string,title:string,description?:string}>  $rows */
    public static function list(string $body, string $button, array $rows): self
    {
        $limits = config('whatsapp.limits');
        $rows = array_slice($rows, 0, $limits['list_rows']);
        $rows = array_map(fn ($r) => ['title' => mb_substr($r['title'], 0, $limits['list_row_title'])] + $r, $rows);

        return new self('list', mb_substr($body, 0, $limits['interactive_body']), [], $rows, mb_substr($button, 0, 20));
    }

    public static function image(string $url, string $caption = ''): self
    {
        return new self('image', $caption, imageUrl: $url);
    }

    /**
     * Foto para ver una vez (solo Telegram): no se puede guardar ni reenviar, y el bot la borra después.
     *
     * @param  array<string,string>  $buttons  id => título
     */
    public static function flashPhoto(string $url, string $caption, array $buttons): self
    {
        $list = array_map(fn ($id, $title) => ['id' => (string) $id, 'title' => $title], array_keys($buttons), $buttons);

        return new self('image', $caption, $list, imageUrl: $url, protected: true);
    }

    /**
     * Tablero de botones (solo Telegram).
     *
     * @param  array<int,array<int,array{id:string,title:string}>>  $rows
     */
    public static function board(string $body, array $rows): self
    {
        return new self('board', $body, board: $rows);
    }

    /**
     * Sticker de reacción. $ref es una URL pública HTTPS del .webp o un media_id ya subido.
     * El cuerpo solo queda en el log de messages, para leer la conversación.
     */
    public static function sticker(string $name, string $ref): self
    {
        return new self('sticker', '[sticker: '.$name.']', sticker: $name, stickerRef: $ref);
    }

    /**
     * Plantilla aprobada en Meta (solo WhatsApp): lo único que se puede mandar pasadas las 24 h. El texto y los títulos
     * de los botones los pone Meta; acá van para leer la conversación.
     *
     * @param  string  $body  el texto de la plantilla, con {{1}}, {{2}}...
     * @param  string[]  $params  lo que reemplaza a {{1}}, {{2}}...
     * @param  array<int,array{type:'url'|'quick_reply',title:string,value:string}>  $buttons  value: el final de la URL, o el id que llega al tocarlo
     */
    public static function template(string $name, string $language, string $body, array $params, array $buttons = []): self
    {
        $filled = preg_replace_callback('/\{\{(\d+)\}\}/', fn ($m) => $params[$m[1] - 1] ?? $m[0], $body);
        $components = [['type' => 'body', 'parameters' => array_map(fn ($p) => ['type' => 'text', 'text' => $p], $params)]];
        foreach ($buttons as $i => $button) {
            $components[] = ['type' => 'button', 'sub_type' => $button['type'], 'index' => (string) $i, 'parameters' => [
                $button['type'] === 'url' ? ['type' => 'text', 'text' => $button['value']] : ['type' => 'payload', 'payload' => $button['value']],
            ]];
        }

        return new self('template', $filled, array_map(fn ($b) => ['id' => $b['value'], 'title' => $b['title']], $buttons),
            template: ['name' => $name, 'language' => ['code' => $language], 'components' => $components]);
    }

    /** Payload para POST /{phone-number-id}/messages de la Cloud API. */
    public function toCloudApi(string $to): array
    {
        $base = ['messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $to];

        return $base + match ($this->type) {
            'text', 'animation' => ['type' => 'text', 'text' => ['body' => $this->body, 'preview_url' => true]],
            'template' => ['type' => 'template', 'template' => $this->template],
            'image' => ['type' => 'image', 'image' => array_filter(['link' => $this->imageUrl, 'caption' => $this->body])],
            'sticker' => ['type' => 'sticker', 'sticker' => str_starts_with($this->stickerRef, 'http')
                ? ['link' => $this->stickerRef]
                : ['id' => $this->stickerRef]],
            'buttons' => ['type' => 'interactive', 'interactive' => [
                'type' => 'button',
                'body' => ['text' => $this->body],
                'action' => ['buttons' => array_map(
                    fn ($b) => ['type' => 'reply', 'reply' => ['id' => $b['id'], 'title' => $b['title']]],
                    $this->buttons,
                )],
            ]],
            'list' => ['type' => 'interactive', 'interactive' => [
                'type' => 'list',
                'body' => ['text' => $this->body],
                'action' => ['button' => $this->listButton, 'sections' => [['title' => 'Opciones', 'rows' => $this->rows]]],
            ]],
        };
    }

    /** Tipo de la fila en messages. */
    public function messageType(): string
    {
        return match ($this->type) {
            'buttons', 'list', 'board' => 'interactive',
            'image' => 'image',
            'sticker' => 'sticker',
            'template' => 'template',
            default => 'text',
        };
    }

    public function toArray(): array
    {
        return array_filter([
            'type' => $this->type,
            'body' => $this->type === 'sticker' ? '' : $this->body,
            'buttons' => $this->buttons,
            'rows' => $this->rows,
            'list_button' => $this->listButton,
            'image_url' => $this->sticker ? Stickers::previewUrl($this->sticker) : $this->imageUrl,
            'sticker' => $this->sticker,
        ], fn ($v) => $v !== null && $v !== []);
    }
}
