<?php

namespace App\WhatsApp;

interface WhatsAppClient
{
    /**
     * Manda un mensaje ya armado (payload de la Cloud API).
     *
     * @return string wa_message_id asignado por Meta
     *
     * @throws WhatsAppException
     */
    public function send(array $payload): string;
}
