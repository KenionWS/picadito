<div class="row" style="margin-bottom:14px">
    <a class="btn small {{ request()->routeIs('admin.calendar') ? '' : 'ghost' }}" href="{{ route('admin.calendar') }}">Juego del día</a>
    <a class="btn small {{ request()->routeIs('admin.extras') ? '' : 'ghost' }}" href="{{ route('admin.extras') }}">Juegos de Telegram</a>
</div>
