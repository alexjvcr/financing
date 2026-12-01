@extends('layouts.dashboard')

@section('title', 'Accesos de '.$usuario->name)
@section('heading', 'Accesos de '.$usuario->name)

@section('content')
    @php
        $isAdministrator = $usuario->isAdministrator();
        $selectedRoles = array_map('intval', old('roles', $usuario->roles->pluck('id')->all()));
    @endphp

    <div class="page-actions">
        <a href="{{ route('usuarios.index') }}" class="btn btn-soft-primary"><x-icon name="arrow-left" /> Usuarios</a>
    </div>

    <form method="POST" action="{{ route('usuarios.update', $usuario) }}">
        @csrf
        @method('PUT')

        <section class="card">
            <h2 class="card-title"><x-icon name="lock" /> Roles</h2>
            <p class="pane-note">{{ $usuario->email }}. Recibe la suma de los accesos de todos sus roles.</p>
            <div class="check-inline">
                @foreach ($roles as $role)
                    <label class="check-item">
                        <input type="checkbox" name="roles[]" value="{{ $role->id }}" @checked(in_array($role->id, $selectedRoles, true))>
                        <span><strong>{{ $role->nombre }}</strong> · {{ $role->descripcion }}</span>
                    </label>
                @endforeach
            </div>
        </section>

        <section class="card section-gap">
            <h2 class="card-title"><x-icon name="eye" /> Acceso a las opciones del menú</h2>
            @if ($isAdministrator)
                <p class="pane-note"><span class="badge badge-success">Acceso total</span> Es administrativo: tiene todas las opciones y no se le pueden quitar. Si le quita el rol administrativo, las excepciones de abajo pasan a aplicarse.</p>
            @else
                <p class="pane-note">"Según rol" deja lo que dan sus roles. "Conceder" le da la opción aunque sus roles no la incluyan; "Denegar" se la quita aunque sus roles la incluyan.</p>
            @endif

            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr><th>Opción</th><th>Por sus roles</th><th>Excepción</th><th>Acceso actual</th></tr>
                    </thead>
                    @foreach ($groups as $group => $permissions)
                        <tbody>
                            <tr class="group-row"><th colspan="4">{{ $group }}</th></tr>
                            @foreach ($permissions as $permission)
                                <tr>
                                    <td>{{ $permission->label() }}</td>
                                    <td>
                                        <span class="badge {{ in_array($permission->value, $fromRoles, true) ? 'badge-success' : 'badge-neutral' }}">{{ in_array($permission->value, $fromRoles, true) ? 'Sí' : 'No' }}</span>
                                    </td>
                                    <td>
                                        <select name="acceso[{{ $permission->value }}]" aria-label="Excepción para {{ $permission->label() }}">
                                            @foreach (['rol' => 'Según rol', 'conceder' => 'Conceder', 'denegar' => 'Denegar'] as $choice => $choiceLabel)
                                                <option value="{{ $choice }}" @selected(old('acceso.'.$permission->value, $overrides[$permission->value]) === $choice)>{{ $choiceLabel }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td>
                                        <span class="badge {{ in_array($permission->value, $effective, true) ? 'badge-success' : 'badge-neutral' }}">{{ in_array($permission->value, $effective, true) ? 'Con acceso' : 'Sin acceso' }}</span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    @endforeach
                </table>
            </div>

            <div class="form-actions section-gap">
                <button type="submit" class="btn btn-primary btn-lg"><x-icon name="check" /> Guardar accesos</button>
                <a href="{{ route('usuarios.index') }}" class="btn btn-lg"><x-icon name="x" /> Cancelar</a>
            </div>
        </section>
    </form>
@endsection
