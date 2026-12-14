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

    /**
     * @param  bool  $inline  true = corre dentro del request del webhook (modo after_response, sin worker)
     */
    public function __construct(public int $messageId, public bool $inline = false) {}

    /** En hosting compartido no hay worker: se procesa en el mismo request, después de responderle 200 al webhook. */
    public static function start(int $messageId): void
    {
        if (config('bocho.inbound_mode') === 'after_response') {
            self::dispatchAfterResponse($messageId, inline: true);
        } else {
            self::dispatch($messageId);
        }
    }

    public function handle(InboundProcessor $processor): void
    {
        $message = Message::find($this->messageId);
        if (! $message) {
            return;
        }

        try {
            // Dentro del webhook no conviene esperar mucho: el proceso PHP queda ocupado.
            $processor->process($message, $this->inline ? 5 : 20);
        } catch (LockTimeoutException) {
            // Otro mensaje del mismo usuario se está procesando.
            if ($this->inline) {
                // Sin worker, queda en la cola de la base y lo levanta el cron (queue:work cada minuto).
                self::dispatch($this->messageId)->delay(now()->addSeconds(3));
            } else {
                $this->release(3);
            }
        }
    }
}
