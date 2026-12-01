@extends('layouts.dashboard')

@section('title', 'Sin acceso')
@section('heading', 'Sin acceso')

@section('content')
    <section class="card">
        <h2 class="card-title"><x-icon name="lock" /> No tiene acceso a esta opción</h2>
        <p class="empty">{{ $exception->getMessage() ?: 'Solicite el acceso a un administrador.' }}</p>
        @if (($home = auth()->user()?->homeUrl()) !== null)
            <p><a href="{{ $home }}" class="btn btn-primary"><x-icon name="arrow-left" /> Ir a mi inicio</a></p>
        @endif
    </section>
@endsection
