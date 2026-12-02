<?php

namespace App\Jobs;

use App\Bot\InboundProcessor;
use App\Models\Message;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessInboundMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public int $messageId) {}

    public function handle(InboundProcessor $processor): void
    {
        $message = Message::find($this->messageId);
        if (! $message) {
            return;
        }

        try {
            $processor->process($message);
        } catch (LockTimeoutException) {
            $this->release(3); // otro mensaje del mismo usuario se está procesando
        }
    }
}
