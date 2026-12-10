@php($labels = ['onboarding' => ['Onboarding', 'yellow'], 'active' => ['Activo', 'green'], 'paused' => ['Pausado', 'gray'], 'blocked' => ['Bloqueado', 'red'], 'unsubscribed' => ['De baja', 'gray']])
@php([$label, $color] = $labels[$user->status] ?? [$user->status, 'gray'])
<span class="badge {{ $color }}">{{ $label }}</span>
@if ($user->bot_paused)<span class="badge orange">Bot pausado</span>@endif
@if ($user->is_test)<span class="badge gray">Test</span>@endif
