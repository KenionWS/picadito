{{-- El nombre para jugar sin cuenta. El navegador recuerda el último. --}}
<input class="field" name="name" value="{{ old('name') }}" placeholder="Tu nombre" aria-label="Tu nombre" minlength="3" maxlength="20" autocomplete="nickname" required>
@error('name')<p class="field-error" role="alert">{{ $message }}</p>@enderror

@push('scripts')
<script>
(() => {
    const field = document.querySelector('.field');
    try {
        field.value ||= localStorage.getItem('bocho-nombre') || '';
        field.form.addEventListener('submit', () => localStorage.setItem('bocho-nombre', field.value));
    } catch {} // sin permiso para guardar, lo escribe de nuevo
})();
</script>
@endpush
