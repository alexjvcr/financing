<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>@yield('title', 'Dashboard') · {{ config('app.name') }}</title>
        <script>
            document.documentElement.dataset.theme = localStorage.getItem('theme')
                ?? (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
        </script>
        <link rel="stylesheet" href="{{ asset('css/dashboard.css') }}">
        <link rel="stylesheet" href="{{ asset('css/theme.css') }}">
    </head>
    <body>
        <div class="app-shell">
            <aside class="sidebar" id="sidebar">
                <div class="sidebar-brand">
                    <span class="brand-mark">F</span>
                    <span class="brand-name">{{ config('app.name') }}</span>
                </div>

                <nav class="sidebar-nav" aria-label="Menú principal">
                    @php
                        $menuUser = auth()->user();
                        $menuReports = array_values(array_filter(\App\Reports\ReportCatalog::menu(), fn (array $report): bool => $menuUser->hasPermission('reportes.'.$report['slug'])));
                        $menuSettings = array_values(array_filter([
                            ['empresas', 'empresas.*', 'empresas.index', 'building', 'Empresas'],
                            ['bancos', 'bancos.*', 'bancos.index', 'layers', 'Bancos'],
                            ['lineas', 'lineas.*', 'lineas.index', 'calendar', 'Líneas de crédito'],
                            ['tipos-tasa', 'tipos-tasa.*', 'tipos-tasa.index', 'activity', 'Tipos de tasa'],
                            ['tipos-pago', 'tipos-pago.*', 'tipos-pago.index', 'dollar', 'Tipos de pago'],
                        ], fn (array $item): bool => $menuUser->hasPermission($item[0])));
                    @endphp

                    @can('permiso', 'dashboard')
                        <a href="{{ route('dashboard') }}" class="nav-link {{ request()->routeIs('dashboard') ? 'is-active' : '' }}">
                            <x-icon name="dashboard" /> Dashboard
                        </a>
                    @endcan
                    @can('permiso', 'prestamos')
                        <a href="{{ route('prestamos.index') }}" class="nav-link {{ request()->routeIs('prestamos.*', 'recibos.anular', 'revisiones.*') ? 'is-active' : '' }}">
                            <x-icon name="banknote" /> Sub Préstamo
                        </a>
                    @endcan
                    @can('permiso', 'recibos')
                        <a href="{{ route('recibos.index') }}" class="nav-link {{ request()->routeIs('recibos.index') ? 'is-active' : '' }}">
                            <x-icon name="file-text" /> Recibos
                        </a>
                    @endcan
                    @can('permiso', 'pagos')
                        <a href="{{ route('recibos.pagos') }}" class="nav-link {{ request()->routeIs('recibos.pagos') ? 'is-active' : '' }}">
                            <x-icon name="dollar" /> Pagos de recibos
                        </a>
                    @endcan
                    @can('permiso', 'anulaciones')
                        <a href="{{ route('anulaciones.index') }}" class="nav-link {{ request()->routeIs('anulaciones.index') ? 'is-active' : '' }}">
                            <x-icon name="x" /> Anulaciones
                        </a>
                    @endcan

                    @if ($menuReports !== [])
                        <p class="nav-section">Reportes</p>
                        <a href="{{ route('reportes.index') }}" class="nav-link {{ request()->routeIs('reportes.index') ? 'is-active' : '' }}">
                            <x-icon name="trending-up" /> Reportes
                        </a>
                        @foreach ($menuReports as $report)
                            @if ($report['available'])
                                <a href="{{ route('reportes.show', $report['slug']) }}" class="nav-link nav-sub {{ request()->route('slug') === $report['slug'] ? 'is-active' : '' }}">
                                    <x-icon :name="$report['icon']" /> {{ $report['title'] }}
                                </a>
                            @else
                                <span class="nav-link nav-sub is-disabled" aria-disabled="true" title="Disponible próximamente">
                                    <x-icon :name="$report['icon']" /> {{ $report['title'] }} <span class="nav-badge">Pronto</span>
                                </span>
                            @endif
                        @endforeach
                    @endif

                    @if ($menuSettings !== [])
                        <p class="nav-section">Configuración</p>
                        @foreach ($menuSettings as [$permission, $pattern, $routeName, $icon, $label])
                            <a href="{{ route($routeName) }}" class="nav-link {{ request()->routeIs($pattern) ? 'is-active' : '' }}">
                                <x-icon :name="$icon" /> {{ $label }}
                            </a>
                        @endforeach
                    @endif

                    @can('permiso', 'administracion')
                        <p class="nav-section">Administración</p>
                        <a href="{{ route('roles.index') }}" class="nav-link {{ request()->routeIs('roles.*') ? 'is-active' : '' }}">
                            <x-icon name="lock" /> Roles y permisos
                        </a>
                        <a href="{{ route('usuarios.index') }}" class="nav-link {{ request()->routeIs('usuarios.*') ? 'is-active' : '' }}">
                            <x-icon name="building" /> Usuarios y accesos
                        </a>
                        <span class="nav-link is-disabled" aria-disabled="true" title="Disponible próximamente">
                            <x-icon name="eye" /> Auditoría <span class="nav-badge">Pronto</span>
                        </span>
                    @endcan
                </nav>

                <div class="sidebar-footer">
                    <div class="sidebar-user">
                        <span class="avatar">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
                        <span class="sidebar-user-text">
                            <strong>{{ auth()->user()->name }}</strong>
                            <small>{{ auth()->user()->email }}</small>
                        </span>
                    </div>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="nav-link logout-link"><x-icon name="logout" /> Cerrar sesión</button>
                    </form>
                </div>
            </aside>

            <div class="sidebar-backdrop" id="sidebar-backdrop"></div>

            <div class="main">
                <header class="topbar">
                    <button type="button" class="icon-button" id="sidebar-toggle" aria-label="Mostrar u ocultar el menú" aria-controls="sidebar">
                        <x-icon name="menu" />
                    </button>

                    <h1 class="topbar-title">@yield('heading', 'Dashboard')</h1>

                    <div class="topbar-actions">
                        <button type="button" class="icon-button" id="theme-toggle" aria-label="Cambiar entre modo claro y oscuro">
                            <x-icon name="moon" class="icon-moon" />
                            <x-icon name="sun" class="icon-sun" />
                        </button>

                        <div class="user-menu" id="user-menu">
                            <button type="button" class="user-button" id="user-menu-button" aria-haspopup="true" aria-expanded="false">
                                <span class="avatar">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
                                <span class="user-button-name">{{ auth()->user()->name }}</span>
                                <x-icon name="chevron-down" class="icon-small" />
                            </button>
                            <div class="user-dropdown" id="user-dropdown" hidden>
                                <div class="user-dropdown-header">
                                    <strong>{{ auth()->user()->name }}</strong>
                                    <small>{{ auth()->user()->email }}</small>
                                </div>
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <button type="submit" class="dropdown-item"><x-icon name="logout" /> Cerrar sesión</button>
                                </form>
                            </div>
                        </div>
                    </div>
                </header>

                <main class="content">
                    @if (session('status'))
                        <p class="alert alert-success" role="status">{{ session('status') }}</p>
                    @endif
                    @if ($errors->any())
                        <div class="alert alert-error" role="alert">
                            <ul>
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @yield('content')
                </main>

                <footer class="page-footer">
                    © {{ now()->year }} {{ config('app.name') }}
                </footer>
            </div>
        </div>

        <dialog id="confirm-dialog" class="modal">
            <form method="dialog">
                <header class="modal-title"><x-icon name="alert" /> <span>Confirmar acción</span></header>
                <p class="modal-message" id="confirm-message"></p>
                <footer class="modal-actions">
                    <button type="submit" value="cancel" class="btn btn-lg"><x-icon name="x" /> Cancelar</button>
                    <button type="submit" value="ok" class="btn btn-primary btn-lg"><x-icon name="check" /> Aceptar</button>
                </footer>
            </form>
        </dialog>

        <script>
            const root = document.documentElement;
            const isDesktop = () => window.matchMedia('(min-width: 1024px)').matches;

            document.getElementById('theme-toggle').addEventListener('click', () => {
                const next = root.dataset.theme === 'dark' ? 'light' : 'dark';
                root.dataset.theme = next;
                localStorage.setItem('theme', next);
            });

            const toggleSidebar = (open) => {
                const className = isDesktop() ? 'sidebar-collapsed' : 'sidebar-open';
                document.body.classList.toggle(className, open ?? undefined);
            };
            document.getElementById('sidebar-toggle').addEventListener('click', () => toggleSidebar());
            document.getElementById('sidebar-backdrop').addEventListener('click', () => document.body.classList.remove('sidebar-open'));

            const userMenu = document.getElementById('user-menu');
            const userMenuButton = document.getElementById('user-menu-button');
            const userDropdown = document.getElementById('user-dropdown');
            const setUserMenu = (open) => {
                userDropdown.hidden = !open;
                userMenuButton.setAttribute('aria-expanded', String(open));
            };
            userMenuButton.addEventListener('click', () => setUserMenu(userDropdown.hidden));
            document.addEventListener('click', (event) => {
                if (! userMenu.contains(event.target)) {
                    setUserMenu(false);
                }
            });
            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape') {
                    setUserMenu(false);
                    document.body.classList.remove('sidebar-open');
                }
            });

            // Los formularios con data-confirm piden confirmación en un diálogo antes de enviarse.
            const confirmDialog = document.getElementById('confirm-dialog');
            document.addEventListener('submit', (event) => {
                const form = event.target;
                const message = form.dataset.confirm;

                if (! message || form.dataset.confirmed) {
                    return;
                }

                event.preventDefault();
                document.getElementById('confirm-message').textContent = message;
                confirmDialog.returnValue = '';
                confirmDialog.addEventListener('close', () => {
                    if (confirmDialog.returnValue === 'ok') {
                        form.dataset.confirmed = '1';
                        form.requestSubmit();
                    }
                }, { once: true });
                confirmDialog.showModal();
            });

            // Barras de pestañas: cada contenedor [data-tabs] cambia sus propias secciones [data-panel].
            document.querySelectorAll('[data-tabs]').forEach((container) => {
                const tabs = container.querySelectorAll('.tab-bar .tab');
                const panels = container.querySelectorAll('[data-panel]');
                const show = (index) => {
                    tabs.forEach((tab) => {
                        const active = tab.dataset.tab === String(index);
                        tab.classList.toggle('is-active', active);
                        tab.setAttribute('aria-selected', active ? 'true' : 'false');
                    });
                    panels.forEach((panel) => { panel.hidden = panel.dataset.panel !== String(index); });
                };

                tabs.forEach((tab) => tab.addEventListener('click', () => show(tab.dataset.tab)));

                // Un campo obligatorio en una pestaña oculta bloquearía el envío en silencio: se abre su pestaña primero.
                container.closest('body').addEventListener('invalid', (event) => {
                    const panel = event.target.closest('[data-panel]');
                    if (panel && container.contains(panel) && panel.hidden) {
                        show(panel.dataset.panel);
                    }
                }, true);
            });

            // Fechas: el formato viene de DATE_FORMAT (config/formats.php). Los campos del componente
            // x-date-input reciben máscara de escritura, validación y selector de calendario; los formularios
            // envían el texto escrito y el servidor lo convierte a yyyy-mm-dd.
            const dateFormat = (() => {
                const settings = @json(\App\Support\DateFormat::forJavaScript());
                const separator = settings.separator;
                const separatorPattern = separator === '-' ? '\\-' : '/';
                const matcher = new RegExp('^' + settings.order.map((part) => (part === 'Y' ? '(\\d{4})' : '(\\d{1,2})')).join(separatorPattern) + '$');
                const pad = (number, size = 2) => String(number).padStart(size, '0');

                // Convierte el texto escrito en números { d, m, Y }, o null si no es una fecha real.
                const parse = (text) => {
                    const match = matcher.exec(String(text).trim());
                    if (! match) {
                        return null;
                    }

                    const values = {};
                    settings.order.forEach((part, index) => { values[part] = Number(match[index + 1]); });
                    const date = new Date(values.Y, values.m - 1, values.d);

                    return date.getFullYear() === values.Y && date.getMonth() === values.m - 1 && date.getDate() === values.d ? values : null;
                };

                return {
                    ...settings,
                    parse,
                    // Texto escrito -> yyyy-mm-dd ('' si no es válido).
                    toIso: (text) => {
                        const values = parse(text);

                        return values ? `${pad(values.Y, 4)}-${pad(values.m)}-${pad(values.d)}` : '';
                    },
                    // yyyy-mm-dd -> texto en el formato configurado.
                    fromIso: (iso) => {
                        const [year, month, day] = String(iso).split('-');
                        const values = { d: day, m: month, Y: year };

                        return iso ? settings.order.map((part) => values[part]).join(separator) : '';
                    },
                    // Agrega el separador automáticamente cuando una parte está completa.
                    mask: (raw, isDeleting) => {
                        let value = raw.replace(new RegExp('[^0-9' + separatorPattern + ']', 'g'), '').slice(0, 10);
                        const parts = value.split(separator);
                        const index = parts.length - 1;

                        if (! isDeleting && index < settings.order.length - 1 && parts[index].length === (settings.order[index] === 'Y' ? 4 : 2)) {
                            value += separator;
                        }

                        return value;
                    },
                };
            })();
            window.dateFormat = dateFormat;

            document.querySelectorAll('[data-date-input]').forEach((box) => {
                const text = box.querySelector('input[type="text"]');
                const picker = box.querySelector('[data-date-picker]');
                const native = box.querySelector('[data-date-native]');

                const validate = () => {
                    const value = text.value.trim();
                    text.setCustomValidity(value === '' || dateFormat.parse(value) ? '' : `Fecha no válida. Use el formato ${dateFormat.placeholder}.`);
                };

                text.addEventListener('input', (event) => {
                    text.value = dateFormat.mask(text.value, Boolean(event.inputType && event.inputType.startsWith('delete')));
                    validate();
                });
                text.addEventListener('change', validate);
                validate();

                if (picker && native) {
                    picker.addEventListener('click', () => {
                        native.value = dateFormat.toIso(text.value);

                        try {
                            native.showPicker();
                        } catch (error) {
                            native.focus();
                        }
                    });

                    native.addEventListener('change', () => {
                        text.value = dateFormat.fromIso(native.value);
                        validate();
                        text.dispatchEvent(new Event('change', { bubbles: true }));
                    });
                }
            });
        </script>
    </body>
</html>
