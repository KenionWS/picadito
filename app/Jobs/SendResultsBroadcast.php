<?php

namespace App\Jobs;

use App\Games\ResultsSummary;
use App\Models\ResultsBroadcast;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SendResultsBroadcast implements ShouldQueue
{
    use Queueable;

    /** Un solo intento: si falla a mitad, apretar de nuevo el botón solo le manda a quien falte. */
    public int $tries = 1;

    public int $timeout = 1800;

    /** Si estuvo esperando más que esto (sin cron ni worker), el resumen ya no tiene sentido. */
    private const MAX_WAIT_SECONDS = 2 * 3600;

    /** 0 en los que se encolaron antes de que existiera este dato: se descartan. */
    public int $queuedAt = 0;

    public function __construct(public int $broadcastId)
    {
        $this->queuedAt = now()->timestamp;
    }

    public function handle(ResultsSummary $summary): void
    {
        $broadcast = ResultsBroadcast::find($this->broadcastId);
        if (! $broadcast || $broadcast->status !== 'queued') {
            return;
        }
        if ($this->queuedAt < now()->timestamp - self::MAX_WAIT_SECONDS) {
            $broadcast->update(['status' => 'failed', 'finished_at' => now()]);

            return;
        }
        $summary->run($broadcast);
    }

    public function failed(?Throwable $e): void
    {
        ResultsBroadcast::whereKey($this->broadcastId)->update(['status' => 'failed', 'finished_at' => now()]);
    }
}
