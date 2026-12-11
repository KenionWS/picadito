@extends('admin.layout')

@section('title', 'Ingresar')
@section('body_class', 'login')

@push('head')
<style>
    body.login { background: var(--bocho-noche) url('{{ route('brand', 'pattern-dark.svg') }}') repeat; background-size: 480px 480px; min-height: 100vh; }
    body.login main { padding-top: 0; }
    .login-box { max-width: 380px; margin: 0 auto; padding: 72px 0 48px; }
    .login-box > img { width: 240px; max-width: 80%; display: block; margin: 0 auto 28px; }
    .login-box .card { box-shadow: 0 12px 40px rgba(0,0,0,.25); border-color: transparent; }
</style>
@endpush

@section('content')
    <div class="login-box">
        <img src="{{ route('brand', 'logo-transparent-dark-bg.svg') }}" alt="Bocho">
        <form method="POST" action="{{ url('/admin/login') }}" class="card" style="display:grid;gap:12px">
            @csrf
            <label>Email<br><input type="email" name="email" value="{{ old('email') }}" required autofocus style="width:100%"></label>
            <label>Clave<br><input type="password" name="password" required style="width:100%"></label>
            <label class="muted"><input type="checkbox" name="remember" value="1"> Recordarme</label>
            @error('email')<p class="error">{{ $message }}</p>@enderror
            <button class="btn" type="submit">Ingresar</button>
        </form>
    </div>
@endsection
