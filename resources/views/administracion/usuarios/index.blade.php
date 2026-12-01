@extends('layouts.dashboard')

@section('title', 'Usuarios y accesos')
@section('heading', 'Usuarios y accesos')

@section('content')
    <section class="card">
        <h2 class="card-title"><x-icon name="plus" /> Agregar usuario del dominio</h2>
        <p class="pane-note">Los usuarios se crean solos la primera vez que inician sesión, sin ningún acceso. Aquí puede darlos de alta antes y asignarles roles.</p>
        <form method="POST" action="{{ route('usuarios.store') }}" class="form-grid">
            @csrf
            <div class="form-field">
                <label for="usuario">Usuario del dominio</label>
                <input id="usuario" type="text" name="usuario" required maxlength="100" placeholder="c-jperez" value="{{ old('usuario') }}">
            </div>
            <div class="form-field">
                <label>Roles</label>
                <div class="check-inline">
                    @foreach ($roles as $role)
                        <label class="check-item">
                            <input type="checkbox" name="roles[]" value="{{ $role->id }}" @checked(in_array($role->id, array_map('intval', old('roles', []))))>
                            <span>{{ $role->nombre }}</span>
                        </label>
                    @endforeach
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><x-icon name="check" /> Agregar</button>
            </div>
        </form>
    </section>

    <section class="card section-gap">
        <div class="card-header">
            <h2 class="card-title">Usuarios <span class="count-badge">{{ $users->count() }}</span></h2>
        </div>
        <div class="table-wrapper">
            <table>
                <thead>
                    <tr><th>Usuario</th><th>Roles</th><th class="numeric">Opciones de menú</th><th>Excepciones</th><th class="numeric">Acciones</th></tr>
                </thead>
                <tbody>
                    @foreach ($users as $user)
                        <tr>
                            <td><strong>{{ $user->name }}</strong><br><small>{{ $user->email }}</small></td>
                            <td>
                                @forelse ($user->roles as $role)
                                    <span class="badge {{ $role->es_administrador ? 'badge-danger' : 'badge-info' }}">{{ $role->nombre }}</span>
                                @empty
                                    <span class="badge badge-neutral">Sin rol</span>
                                @endforelse
                            </td>
                            <td class="numeric">{{ count($user->permissions()) }} de {{ $total }}</td>
                            <td>
                                @if (count($user->permisos_concedidos ?? []) > 0)
                                    <span class="badge badge-success">+{{ count($user->permisos_concedidos) }} concedida(s)</span>
                                @endif
                                @if (count($user->permisos_denegados ?? []) > 0)
                                    <span class="badge badge-danger">−{{ count($user->permisos_denegados) }} denegada(s)</span>
                                @endif
                            </td>
                            <td class="actions">
                                <a href="{{ route('usuarios.edit', $user) }}" class="btn btn-small"><x-icon name="eye" /> Editar accesos</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endsection
