@extends('admin.layout')

@section('title', 'Textos del bot')

@push('head')
<style>
    .texts-tools { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; position: sticky; top: 0; z-index: 2; background: var(--bocho-crema); padding: 10px 0; }
    .texts-tools input[type=search] { flex: 1; min-width: 220px; }
    .text-group h2 { margin: 22px 0 8px; font-size: 18px; }
    .text-row { display: grid; grid-template-columns: 230px 1fr; gap: 14px; padding: 12px 0; border-top: 1px solid var(--borde); }
    .text-row:first-of-type { border-top: 0; }
    .text-row code { font-size: 13px; word-break: break-all; }
    .text-row textarea { width: 100%; box-sizing: border-box; min-height: 44px; resize: vertical; font-size: 14px; line-height: 1.4; }
    .tag { display: inline-block; font-size: 11px; font-weight: 700; padding: 1px 7px; border-radius: 99px; background: var(--bocho-ambar); color: var(--bocho-noche); margin-left: 4px; }
    .vars { margin-top: 4px; }
    .vars span { display: inline-block; font-family: ui-monospace, monospace; font-size: 12px; background: #eef2ff; color: var(--bocho-azul); border-radius: 5px; padding: 0 5px; margin: 2px 2px 0 0; }
    .text-row .actions { margin-top: 6px; }
    @media (max-width: 760px) { .text-row { grid-template-columns: 1fr; gap: 6px; } }
</style>
@endpush

@section('content')
    @php($canEdit = auth('admin')->user()->canEdit())
    <h1>Textos del bot</h1>
    <p class="muted" style="margin-top:0">
        Todo lo que dice el bot. Lo que está entre llaves, como <code>{score}</code>, lo completa el bot con el dato de cada persona: si lo borrás, esa parte deja de aparecer.
        Para negrita en WhatsApp usá <code>*así*</code>. Los cambios se ven en el próximo mensaje, sin deploy.
    </p>

    <form method="POST" action="{{ route('admin.texts.update') }}" id="texts-form">
        @csrf
        <div class="texts-tools">
            <input type="search" id="texts-filter" placeholder="Buscar por texto o clave (ej.: cómo funciona, ranking, Conexiones)…" autocomplete="off">
            <label class="row muted" style="gap:6px"><input type="checkbox" id="texts-edited"> Solo editados</label>
            @if ($canEdit)<button class="btn">Guardar cambios</button>@endif
        </div>

        @foreach ($groups as $group => $texts)
            <section class="text-group card" style="margin-bottom:12px" data-group>
                <h2 style="margin-top:0">{{ $group }}</h2>
                @foreach ($texts as $t)
                    <div class="text-row" data-row data-search="{{ mb_strtolower($t['key'].' '.$t['text'].' '.$group) }}" data-edited="{{ $t['edited'] ? 1 : 0 }}">
                        <div>
                            <code>{{ $t['key'] }}</code>
                            @if ($t['edited'])<span class="tag">Editado</span>@endif
                            @if ($t['vars'])
                                <div class="vars">@foreach ($t['vars'] as $var)<span>{{ '{'.$var.'}' }}</span>@endforeach</div>
                            @endif
                        </div>
                        <div>
                            <textarea name="texts[{{ $t['key'] }}]" rows="{{ min(12, max(1, substr_count($t['text'], "\n") + 1 + intdiv(mb_strlen($t['text']), 110))) }}" maxlength="4096" @disabled(! $canEdit)>{{ old('texts.'.$t['key'], $t['text']) }}</textarea>
                            @error('texts.'.$t['key'])<p class="field-error">{{ $message }}</p>@enderror
                            @if ($t['edited'] && $canEdit)
                                <div class="actions">
                                    <button class="btn ghost small" formaction="{{ route('admin.texts.reset', $t['key']) }}"
                                            onclick="return confirm('¿Volver al texto original? Se pierde lo editado.')">Restablecer el original</button>
                                    <details style="display:inline-block;margin-left:8px" class="muted"><summary>Ver original</summary><pre style="white-space:pre-wrap;font-family:inherit">{{ $t['default'] }}</pre></details>
                                </div>
                            @endif
                        </div>
                    </div>
                @endforeach
            </section>
        @endforeach

        @if ($canEdit)<button class="btn">Guardar cambios</button>@endif
    </form>
@endsection

@push('scripts')
<script>
    (() => {
        const filter = document.getElementById('texts-filter');
        const edited = document.getElementById('texts-edited');
        const norm = s => s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
        function apply() {
            const q = norm(filter.value.trim());
            document.querySelectorAll('[data-group]').forEach(group => {
                let visible = 0;
                group.querySelectorAll('[data-row]').forEach(row => {
                    const show = (!q || norm(row.dataset.search).includes(q)) && (!edited.checked || row.dataset.edited === '1');
                    row.style.display = show ? '' : 'none';
                    visible += show ? 1 : 0;
                });
                group.style.display = visible ? '' : 'none';
            });
        }
        filter.addEventListener('input', apply);
        edited.addEventListener('change', apply);
    })();
</script>
@endpush
