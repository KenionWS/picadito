<?php

namespace App\WhatsApp;

use RuntimeException;

class WhatsAppException extends RuntimeException
{
    public function __construct(string $message, public readonly array $details = [])
    {
        parent::__construct($message);
    }
}
