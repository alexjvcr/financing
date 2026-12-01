@extends('layouts.dashboard')

@section('title', $report->title())
@section('heading', $report->title())

@section('content')
    @php
        $money = fn ($value) => $value === null ? '—' : number_format($value, 2);
        $excelUrl = route('reportes.excel', ['slug' => $report->slug(), 'dias' => $filters['days'], 'moneda' => $filters['currency']]);
        $tabs = [
            'overdue' => ['alert', 'Cuotas vencidas ('.$data['overdue']->count().')'],
            'upcoming' => ['calendar', 'Próximas cuotas ('.$data['upcoming']->count().')'],
            'lines' => ['layers', 'Líneas por vencer ('.$data['lines']->count().')'],
            'maturing' => ['banknote', 'Sub préstamos por vencer ('.$data['maturing']->count().')'],
        ];
    @endphp

    <div class="page-actions">
        <a href="{{ route('reportes.index') }}" class="btn btn-soft-primary"><x-icon name="arrow-left" /> Reportes</a>
        <a href="{{ $excelUrl }}" class="btn btn-primary"><x-icon name="file-text" /> Descargar Excel</a>
    </div>

    <section class="card search-box">
        <h2 class="card-title"><x-icon name="search" /> Filtros</h2>
        <form method="GET" action="{{ route('reportes.show', $report->slug()) }}" class="search-form">
            <div class="search-field search-field-small">
                <label for="dias">Horizonte</label>
                <select id="dias" name="dias">
                    @foreach ($data['horizons'] as $horizon)
                        <option value="{{ $horizon }}" @selected($filters['days'] === $horizon)>{{ $horizon }} días</option>
                    @endforeach
                </select>
            </div>
            <div class="search-field search-field-small">
                <label for="moneda">Moneda</label>
                <select id="moneda" name="moneda">
                    <option value="">Todas</option>
                    @foreach ($data['currencies'] as $currency)
                        <option value="{{ $currency }}" @selected($filters['currency'] === $currency)>{{ $currency }}</option>
                    @endforeach
                </select>
            </div>
            <div class="search-field">
                <label>Corte y horizonte</label>
                <p class="report-date">@fecha($data['as_of']) → @fecha($data['horizon'])</p>
            </div>
            <div class="search-actions">
                <button type="submit" class="btn btn-primary"><x-icon name="search" /> Aplicar</button>
                <a href="{{ route('reportes.show', $report->slug()) }}" class="btn"><x-icon name="x" /> Limpiar</a>
            </div>
        </form>
    </section>

    @forelse ($data['totals'] as $total)
        <h3 class="report-subtitle">{{ $total['currency'] }}</h3>
        <section class="stat-grid" aria-label="Resumen en {{ $total['currency'] }}">
            <article class="card stat {{ $total['overdue_count'] > 0 ? 'stat-danger' : '' }}">
                <span class="stat-icon"><x-icon name="alert" /></span>
                <div>
                    <p class="stat-label">Cuotas vencidas</p>
                    <p class="stat-value">{{ $total['overdue_count'] }}</p>
                    <p class="stat-hint">{{ $money($total['overdue_amount']) }} por regularizar</p>
                </div>
            </article>
            <article class="card stat">
                <span class="stat-icon"><x-icon name="calendar" /></span>
                <div>
                    <p class="stat-label">Cuotas por vencer</p>
                    <p class="stat-value">{{ $total['upcoming_count'] }}</p>
                    <p class="stat-hint">{{ $money($total['upcoming_amount']) }} · {{ $total['imminent_count'] }} en 7 días o menos</p>
                </div>
            </article>
            <article class="card stat">
                <span class="stat-icon"><x-icon name="layers" /></span>
                <div>
                    <p class="stat-label">Líneas que vencen</p>
                    <p class="stat-value">{{ $total['lines_count'] }}</p>
                    <p class="stat-hint">Incluye las ya vencidas</p>
                </div>
            </article>
            <article class="card stat">
                <span class="stat-icon"><x-icon name="banknote" /></span>
                <div>
                    <p class="stat-label">Sub préstamos que vencen</p>
                    <p class="stat-value">{{ $total['maturing_count'] }}</p>
                    <p class="stat-hint">Saldo {{ $money($total['maturing_balance']) }}</p>
                </div>
            </article>
        </section>
    @empty
        <section class="card"><p class="empty">Sin alertas: no hay cuotas vencidas ni vencimientos dentro de {{ $filters['days'] }} días.</p></section>
    @endforelse

    <div class="section-gap" data-tabs>
        <div class="tab-bar" role="tablist">
            @foreach ($tabs as $key => [$icon, $label])
                <button type="button" class="tab {{ $loop->first ? 'is-active' : '' }}" role="tab" data-tab="{{ $key }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">
                    <x-icon :name="$icon" /> {{ $label }}
                </button>
            @endforeach
        </div>

        <section class="card tab-pane" data-panel="overdue" role="tabpanel">
            @if ($data['overdue']->isEmpty())
                <p class="empty">No hay cuotas vencidas.</p>
            @else
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr><th>Banco</th><th>Línea</th><th>Sub préstamo</th><th>Moneda</th><th class="numeric">Cuota</th><th>Vencimiento</th><th class="numeric">Días de atraso</th><th class="numeric">Principal</th><th class="numeric">Interés</th><th class="numeric">Total</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($data['overdue'] as $item)
                                <tr class="row-overdue">
                                    <td>{{ $item['bank'] }}</td>
                                    <td>{{ $item['line'] }}</td>
                                    <td><a href="{{ route('prestamos.show', $item['loan_id']) }}"><strong>{{ $item['number'] }}</strong></a></td>
                                    <td>{{ $item['currency'] }}</td>
                                    <td class="numeric">{{ $item['installment'] }}</td>
                                    <td>@fecha($item['due'])</td>
                                    <td class="numeric is-negative">{{ $item['days_overdue'] }}</td>
                                    <td class="numeric">{{ $money($item['principal']) }}</td>
                                    <td class="numeric">{{ $money($item['interest']) }}</td>
                                    <td class="numeric"><strong>{{ $money($item['total']) }}</strong></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <section class="card tab-pane" data-panel="upcoming" role="tabpanel" hidden>
            @if ($data['upcoming']->isEmpty())
                <p class="empty">No hay cuotas por vencer en {{ $filters['days'] }} días.</p>
            @else
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr><th>Banco</th><th>Línea</th><th>Sub préstamo</th><th>Moneda</th><th class="numeric">Cuota</th><th>Vencimiento</th><th class="numeric">Días</th><th class="numeric">Principal</th><th class="numeric">Interés</th><th class="numeric">Total</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($data['upcoming'] as $item)
                                <tr>
                                    <td>{{ $item['bank'] }}</td>
                                    <td>{{ $item['line'] }}</td>
                                    <td><a href="{{ route('prestamos.show', $item['loan_id']) }}"><strong>{{ $item['number'] }}</strong></a></td>
                                    <td>{{ $item['currency'] }}</td>
                                    <td class="numeric">{{ $item['installment'] }}</td>
                                    <td>@fecha($item['due']) @if ($item['imminent'])<span class="badge badge-danger">Inminente</span>@endif</td>
                                    <td class="numeric">{{ $item['days'] }}</td>
                                    <td class="numeric">{{ $money($item['principal']) }}</td>
                                    <td class="numeric">{{ $money($item['interest']) }}</td>
                                    <td class="numeric"><strong>{{ $money($item['total']) }}</strong></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <section class="card tab-pane" data-panel="lines" role="tabpanel" hidden>
            @if ($data['lines']->isEmpty())
                <p class="empty">Ninguna línea vence en {{ $filters['days'] }} días.</p>
            @else
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr><th>Banco</th><th>Línea</th><th>Moneda</th><th>Vence la línea</th><th class="numeric">Días</th><th class="numeric">Límite</th><th class="numeric">Saldo</th><th class="numeric">Disponible</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($data['lines'] as $item)
                                <tr class="{{ $item['days'] < 0 ? 'row-overdue' : '' }}">
                                    <td>{{ $item['bank'] }}</td>
                                    <td><strong>{{ $item['line'] }}</strong></td>
                                    <td>{{ $item['currency'] }}</td>
                                    <td>@fecha($item['expires']) @if ($item['days'] < 0)<span class="badge badge-danger">Vencida</span>@endif</td>
                                    <td class="numeric {{ $item['days'] < 0 ? 'is-negative' : '' }}">{{ $item['days'] }}</td>
                                    <td class="numeric">{{ $money($item['limit']) }}</td>
                                    <td class="numeric">{{ $money($item['balance']) }}</td>
                                    <td class="numeric">{{ $money($item['available']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <section class="card tab-pane" data-panel="maturing" role="tabpanel" hidden>
            @if ($data['maturing']->isEmpty())
                <p class="empty">Ningún sub préstamo llega a su vencimiento final en {{ $filters['days'] }} días.</p>
            @else
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr><th>Banco</th><th>Línea</th><th>Sub préstamo</th><th>Moneda</th><th>Vencimiento final</th><th class="numeric">Días</th><th class="numeric">Saldo</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($data['maturing'] as $item)
                                <tr>
                                    <td>{{ $item['bank'] }}</td>
                                    <td>{{ $item['line'] }}</td>
                                    <td><a href="{{ route('prestamos.show', $item['loan_id']) }}"><strong>{{ $item['number'] }}</strong></a></td>
                                    <td>{{ $item['currency'] }}</td>
                                    <td>@fecha($item['maturity'])</td>
                                    <td class="numeric">{{ $item['days'] }}</td>
                                    <td class="numeric">{{ $money($item['balance']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
@endsection
