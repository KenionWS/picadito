{{-- La carita con lo que dice. $lines: lo que va diciendo, una frase cada tanto. $rest: su cara de siempre (mira o reto).
     Las medidas son las de brand/icon.svg. Si hay un [data-score], lo cuenta desde 0. --}}
<div class="stage" aria-hidden="true">
    <div class="bubble">{{ $lines[0] }}</div>
    <div class="face" data-mood="mira">
        <svg viewBox="46 46 420 420" aria-hidden="true">
            <defs>
                <clipPath id="ojo-i"><rect x="145.9" y="186.9" width="97.3" height="97.3" rx="29.2"/></clipPath>
                <clipPath id="ojo-d"><rect x="268.8" y="186.9" width="97.3" height="97.3" rx="29.2"/></clipPath>
            </defs>
            <circle cx="256" cy="256" r="204.8" fill="#2F5BFF"/>
            <g class="open">
                @foreach (['i' => 145.9, 'd' => 268.8] as $side => $x)
                    <g clip-path="url(#ojo-{{ $side }})">
                        <rect x="{{ $x }}" y="186.9" width="97.3" height="97.3" fill="#fff"/>
                        <rect class="pupil" x="{{ $x + 25.3 }}" y="212.2" width="46.7" height="46.7" rx="14" fill="#14213D"/>
                    </g>
                    <path class="lid" fill="#2F5BFF" d="{{ $side === 'i' ? 'M140 180H250V232L140 196Z' : 'M262 180H372V196L262 232Z' }}"/>
                @endforeach
            </g>
            <g class="happy" fill="none" stroke="#fff" stroke-width="27.2" stroke-linecap="round"><path d="M157.6 242.3Q194.6 175.8 231.5 242.3"/><path d="M280.5 242.3Q317.4 175.8 354.4 242.3"/></g>
            <g class="flat" stroke="#fff" stroke-width="27.2" stroke-linecap="round"><path d="M157.6 231.2H231.5"/><path d="M280.5 231.2H354.4"/></g>
        </svg>
    </div>
</div>

@push('scripts')
<script>
(() => {
    const face = document.querySelector('.face'), bubble = document.querySelector('.bubble'), score = document.querySelector('[data-score]');
    const still = matchMedia('(prefers-reduced-motion: reduce)').matches;
    let rest = @json($rest ?? 'reto');
    let lines = @json($lines), moody = true, line = 0, touched = 0, back;

    const look = (x, y) => { face.style.setProperty('--px', x + 'px'); face.style.setProperty('--py', y + 'px'); };
    const mood = (name, ms) => { clearTimeout(back); face.dataset.mood = name; if (ms) back = setTimeout(() => face.dataset.mood = rest, ms); };

    // Sigue el dedo o el mouse. Sin nada que mirar, mira para cualquier lado.
    addEventListener('pointermove', follow, { passive: true });
    addEventListener('pointerdown', follow, { passive: true });
    function follow(e) {
        const r = face.getBoundingClientRect(), dx = e.clientX - r.left - r.width / 2, dy = e.clientY - r.top - r.height / 2, d = Math.hypot(dx, dy) || 1, k = Math.min(1, d / 90);
        look(dx / d * 23 * k, dy / d * 23 * k);
        touched = Date.now();
    }

    const show = (text, hop) => {
        bubble.textContent = text;
        if (still) return;
        bubble.classList.remove('again'); face.classList.remove('hop');
        void face.offsetWidth; // para que la animación arranque de nuevo
        bubble.classList.add('again');
        if (hop) face.classList.add('hop');
    };
    // Cada tanto dice otra cosa y cambia de cara.
    let timer;
    const turn = () => {
        clearInterval(timer);
        if (still || lines.length < 2) return;
        timer = setInterval(() => {
            if (document.hidden) return;
            line = (line + 1) % lines.length;
            show(lines[line], line % 2);
            if (moody) mood(['feliz', rest, 'plano', rest][line % 4], 2200);
        }, 5000);
    };
    turn();
    // Para las páginas que la hacen reaccionar: qué dice (y qué sigue diciendo después), qué cara le queda y a qué elemento mira.
    window.carita = {
        say: (text, hop, next = []) => { lines = [text, ...next]; line = 0; moody = false; show(text, hop); turn(); },
        rest: name => { rest = name; mood(name); },
        lookAt: el => { const r = el.getBoundingClientRect(); follow({ clientX: r.left + r.width / 2, clientY: r.top + r.height / 2 }); },
    };
    face.addEventListener('animationend', e => { if (e.animationName === 'hop') face.classList.remove('hop'); });

    if (still) {
        mood(rest);
    } else {
        const blink = () => { face.classList.add('blink'); setTimeout(() => face.classList.remove('blink'), 110); setTimeout(blink, 1800 + Math.random() * 3200); };
        setTimeout(blink, 1500);
        setInterval(() => { if (Date.now() - touched > 2500) look((Math.random() * 2 - 1) * 22, Math.random() * 30 - 8); }, 1700);

        if (score) { // cuenta hasta el puntaje; la carita lo mira y después te mira a vos
            const end = +score.dataset.score, started = performance.now() + 500;
            score.textContent = 0;
            look(0, 23); touched = Date.now();
            requestAnimationFrame(function step(now) {
                const t = Math.min(1, Math.max(0, (now - started) / 1100));
                score.textContent = Math.round(end * (1 - (1 - t) ** 3));
                if (t < 1) return requestAnimationFrame(step);
                score.classList.add('done');
                look(0, 0);
                mood(rest);
            });
        } else {
            setTimeout(() => mood(rest), 1300);
        }
    }
})();
</script>
@endpush
