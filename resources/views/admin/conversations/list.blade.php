@forelse ($users as $u)
    @php
        $last = $lastMessages[$u->last_message_id] ?? null;
        $confused = $lastInbound[$u->last_inbound_id] ?? null;
        $phone = $u->is_test ? 'simulador' : auth('admin')->user()->phone($u->wa_id);
        $name = $u->alias ?? $u->profile_name ?? $phone;
        $color = $u->status === 'blocked' ? 'gray' : ($u->bot_paused ? 'green' : ($confused ? 'red' : ''));
        $at = $last?->created_at;
        $when = match (true) {
            $at === null => '',
            $at->isToday() => $at->format('H:i'),
            $at->isYesterday() => 'ayer',
            $at->gt(now()->subDays(6)) => $at->copy()->locale('es')->translatedFormat('D'),
            default => $at->format('d/m'),
        };
        $text = $last?->type === 'sticker' ? 'Sticker' : \Illuminate\Support\Str::limit(trim(preg_replace(['/[*~]/', '/\s+/'], ['', ' '], (string) $last?->body)), 80);
    @endphp
    <a class="contact {{ ($selected?->id ?? null) === $u->id ? 'active' : '' }}" data-id="{{ $u->id }}" title="{{ $phone }}"
       href="{{ route('admin.conversations.show', [$u, ...array_filter(['estado' => $filter, 'canal' => $channel, 'q' => $q])]) }}">
        <span class="avatar {{ $color }}">{{ \App\Http\Controllers\Admin\ConversationController::initials($name) }}</span>
        <span class="contact-body">
            <div><b>{{ $name }}</b><time>{{ $when }}</time></div>
            <div><span class="last">{{ $last?->direction === 'out' ? ($last->sent_by === 'admin' ? 'Vos: ' : 'Bot: ') : '' }}{{ $text }}</span>
                @if ($u->telegram_id)<span class="badge gray" style="font-size:10px;padding:0 6px" title="Juega por Telegram">TG</span>@endif
                @if ($u->status !== 'blocked' && $u->bot_paused)<span class="dot green" title="Bot pausado"></span>@elseif ($confused)<span class="dot red" title="El bot no entendió su último mensaje"></span>@endif</div>
        </span>
    </a>
@empty
    <p class="muted" style="text-align:center;padding:40px 16px">No hay conversaciones{{ $q !== '' || $filter || $channel ? ' con ese filtro' : ' todavía' }}.</p>
@endforelse
{{ $users->links('admin.pagination') }}
