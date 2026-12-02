@extends('admin.layout')

@section('title', 'Ingresar')

@section('content')
    <div style="max-width:380px;margin:64px auto">
        <img src="{{ route('brand', 'logo-light.svg') }}" alt="Picadito" style="height:44px;display:block;margin:0 auto 24px">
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
