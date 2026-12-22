{{-- Cuenta el toque en el botón para jugar de una invitación ($kind: challenge o league). --}}
@push('scripts')
<script>
document.querySelector('.go a').addEventListener('click', () => {
    const data = new FormData();
    data.append('_token', @json(csrf_token()));
    navigator.sendBeacon(@json(route('invitation.clicked', $kind)), data);
});
</script>
@endpush
