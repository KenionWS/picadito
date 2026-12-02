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

    public function __construct(public int $broadcastId) {}

    public function handle(ResultsSummary $summary): void
    {
        $broadcast = ResultsBroadcast::find($this->broadcastId);
        if ($broadcast && $broadcast->status === 'queued') {
            $summary->run($broadcast);
        }
    }

    public function failed(?Throwable $e): void
    {
        ResultsBroadcast::whereKey($this->broadcastId)->update(['status' => 'failed', 'finished_at' => now()]);
    }
}
