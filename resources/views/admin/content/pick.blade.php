@extends('admin.layout')

@section('title', 'Nuevo contenido')

@section('content')
    <p><a href="{{ route('admin.content') }}">← Contenido</a></p>
    <h1>¿Para qué juego?</h1>
    <div class="grid stats">
        @foreach ($games as $g)
            <a class="stat" style="text-decoration:none;color:inherit" href="{{ route('admin.content.create', ['game' => $g->code]) }}">
                <b>{{ $g->emoji }}</b>{{ $g->name }}
            </a>
        @endforeach
    </div>
@endsection
