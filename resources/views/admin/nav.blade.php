{{-- Menú: cinco secciones; las pantallas de cada una van en pestañas (en el layout). --}}
@php($waiting = \App\Models\User::awaitingReply()->count())
<header class="top">
    <a class="logo" href="{{ route('admin.today') }}"><img src="{{ route('brand', 'logo-transparent-dark-bg.svg') }}" alt="Bocho"></a>
    <nav aria-label="Menú">
        @foreach ($sections as $s)
            <a href="{{ route($s['pages'][0][1]) }}" @if ($s === $current) class="active" aria-current="true" @endif>
                <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $s['icon'] !!}</svg>
                <span>{{ $s['name'] }}</span>
                @if ($s['name'] === 'Gente' && $waiting)<em title="Esperan respuesta" aria-label="{{ $waiting }} esperan respuesta">{{ $waiting }}</em>@endif
            </a>
        @endforeach
    </nav>
    <div class="who">
        <span>{{ $admin->email }}</span>
        <form method="POST" action="{{ route('admin.logout') }}">@csrf<button class="link">Salir</button></form>
    </div>
</header>
