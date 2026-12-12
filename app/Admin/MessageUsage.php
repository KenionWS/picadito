<?php

namespace App\Admin;

use App\Models\Message;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Cuántos mensajes mandó el bot este mes contra los gratis de Meta. Cada burbuja es un mensaje (también los
 * stickers). Los del simulador no cuentan, porque no salen a WhatsApp; los que fallaron, tampoco.
 */
class MessageUsage
{
    public function current(): array
    {
        $now = CarbonImmutable::now(config('app.timezone'));
        $free = (int) config('whatsapp.free_service_messages');
        $month = $this->sent($now->startOfMonth());
        $total = (clone $month)->count();
        $today = $this->sent($now->startOfDay());
        $todayCount = (clone $today)->count();
        $people = (clone $today)->distinct()->count('user_id');
        $extra = max(0, $total - $free);

        return [
            'total' => $total,
            'free' => $free,
            'left' => max(0, $free - $total),
            'extra' => $extra,
            'percent' => min(100, (int) floor($total / max(1, $free) * 100)),
            'cost' => $extra * (float) config('whatsapp.service_message_usd'),
            'rate' => (float) config('whatsapp.service_message_usd'),
            'billed' => (clone $month)->where('billable', true)->count(), // confirmados por Meta en los webhooks
            'today' => $todayCount,
            'per_person' => $people ? round($todayCount / $people, 1) : null,
            'failed' => $this->out($now->startOfMonth())->where('delivery_status', 'failed')->count(),
            'resets' => $now->addMonthNoOverflow()->startOfMonth(),
        ];
    }

    private function sent(CarbonImmutable $from): Builder
    {
        return $this->out($from)->whereIn('delivery_status', ['sent', 'delivered', 'read']);
    }

    private function out(CarbonImmutable $from): Builder
    {
        return Message::query()->where('direction', 'out')->where('type', '!=', 'template')
            ->where('created_at', '>=', $from)
            ->whereHas('user', fn ($q) => $q->where('is_test', false));
    }
}
