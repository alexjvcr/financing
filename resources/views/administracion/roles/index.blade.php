@extends('layouts.dashboard')

@section('title', 'Roles y permisos')
@section('heading', 'Roles y permisos')

@section('content')
    <p class="pane-note">Cada rol agrupa las opciones del menú a las que tienen acceso quienes lo tienen. Un usuario puede tener varios roles y recibe la suma de sus accesos; en <a href="{{ route('usuarios.index') }}">Usuarios y accesos</a> se le puede conceder o quitar una opción en particular.</p>

    @foreach ($roles as $role)
        <section class="card section-gap">
            <div class="card-header">
                <h2 class="card-title"><x-icon name="lock" /> {{ $role->nombre }} <span class="count-badge">{{ $role->usuarios_count }} usuario(s)</span></h2>
            </div>
            <p class="pane-note">{{ $role->descripcion }}</p>

            @if ($role->es_administrador)
                <p class="pane-note"><span class="badge badge-success">Acceso total</span> Todas las opciones del menú, incluida la administración de roles y usuarios. No se puede editar.</p>
            @else
                @php $granted = $role->grantedPermissions(); @endphp
                <form method="POST" action="{{ route('roles.update', $role) }}" class="role-form">
                    @csrf
                    @method('PUT')
                    <div class="check-groups">
                        @foreach ($groups as $group => $permissions)
                            <fieldset class="check-group">
                                <legend>{{ $group }}</legend>
                                @foreach ($permissions as $permission)
                                    <label class="check-item">
                                        <input type="checkbox" name="permisos[]" value="{{ $permission->value }}" @checked(in_array($permission->value, $granted, true))>
                                        <span>{{ $permission->label() }}</span>
                                    </label>
                                @endforeach
                            </fieldset>
                        @endforeach
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary"><x-icon name="check" /> Guardar {{ $role->nombre }}</button>
                    </div>
                </form>
            @endif
        </section>
    @endforeach
@endsection
