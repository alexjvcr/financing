@extends('layouts.dashboard')

@section('title', $report->title())
@section('heading', $report->title())

@section('content')
    @php
        $summary = $data['summary'];
        $currency = $filters['currency'];
        $money = fn ($value) => $value === null ? '—' : number_format($value, 2);
        $excelUrl = route('reportes.excel', [
            'slug' => $report->slug(),
            'moneda' => $currency,
            'caja_inicial' => $filters['opening_cash'],
            'flujo_semanal' => $filters['weekly_operating'],
            'caja_minima' => $filters['minimum_cash'],
        ]);
    @endphp

    <div class="page-actions">
        <a href="{{ route('reportes.index') }}" class="btn btn-soft-primary"><x-icon name="arrow-left" /> Reportes</a>
        <a href="{{ $excelUrl }}" class="btn btn-primary"><x-icon name="file-text" /> Descargar Excel</a>
    </div>

    <section class="card search-box">
        <h2 class="card-title"><x-icon name="search" /> Supuestos</h2>
        <form method="GET" action="{{ route('reportes.show', $report->slug()) }}" class="search-form">
            <div class="search-field search-field-small">
                <label for="moneda">Moneda</label>
                <select id="moneda" name="moneda">
                    @foreach ($data['currencies'] as $option)
                        <option value="{{ $option }}" @selected($currency === $option)>{{ $option }}</option>
                    @endforeach
                </select>
            </div>
            <div class="search-field search-field-small">
                <label for="caja_inicial">Caja inicial</label>
                <input id="caja_inicial" type="number" step="0.01" name="caja_inicial" value="{{ $filters['opening_cash'] }}">
            </div>
            <div class="search-field search-field-small">
                <label for="flujo_semanal">Flujo operativo neto semanal</label>
                <input id="flujo_semanal" type="number" step="0.01" name="flujo_semanal" value="{{ $filters['weekly_operating'] }}">
            </div>
            <div class="search-field search-field-small">
                <label for="caja_minima">Caja mínima</label>
                <input id="caja_minima" type="number" step="0.01" min="0" name="caja_minima" value="{{ $filters['minimum_cash'] }}">
            </div>
            <div class="search-field">
                <label>Horizonte</label>
                <p class="report-date">@fecha($data['as_of']) → @fecha($data['horizon'])</p>
            </div>
            <div class="search-actions">
                <button type="submit" class="btn btn-primary"><x-icon name="search" /> Calcular</button>
                <a href="{{ route('reportes.show', $report->slug()) }}" class="btn"><x-icon name="x" /> Limpiar</a>
            </div>
        </form>
        <p class="pane-note">El servicio de la deuda sale de los planes de pago; la caja inicial, el flujo operativo neto semanal (cobros menos pagos de operación) y la caja mínima son supuestos que usted indica. Las cuotas vencidas se cargan a la semana 1.</p>
    </section>

    @if ($currency === null)
        <section class="card"><p class="empty">No hay líneas de crédito activas.</p></section>
    @else
        <section class="stat-grid" aria-label="Resumen del flujo en {{ $currency }}">
            <article class="card stat">
                <span class="stat-icon"><x-icon name="calendar" /></span>
                <div>
                    <p class="stat-label">Servicio de la deuda (13 semanas)</p>
                    <p class="stat-value">{{ $money($summary['service']) }}</p>
                    <p class="stat-hint">Principal {{ $money($summary['principal']) }} · interés {{ $money($summary['interest']) }} {{ $currency }}</p>
                </div>
            </article>
            <article class="card stat">
                <span class="stat-icon"><x-icon name="dollar" /></span>
                <div>
                    <p class="stat-label">Caja final proyectada</p>
                    <p class="stat-value">{{ $money($summary['closing']) }}</p>
                    <p class="stat-hint">Mínima en el período {{ $money($summary['lowest_cash']) }}</p>
                </div>
            </article>
            <article class="card stat {{ $summary['peak_shortfall'] > 0 ? 'stat-danger' : '' }}">
                <span class="stat-icon"><x-icon name="alert" /></span>
                <div>
                    <p class="stat-label">Necesidad de liquidez</p>
                    <p class="stat-value">{{ $money($summary['peak_shortfall']) }}</p>
                    <p class="stat-hint">
                        @if ($summary['weeks_short'] > 0)
                            {{ $summary['weeks_short'] }} semana(s) bajo la caja mínima, desde la semana {{ $summary['first_short_week'] }}
                        @else
                            La caja se mantiene sobre el mínimo
                        @endif
                    </p>
                </div>
            </article>
            <article class="card stat">
                <span class="stat-icon"><x-icon name="layers" /></span>
                <div>
                    <p class="stat-label">Disponible en líneas</p>
                    <p class="stat-value">{{ $money($summary['available_credit']) }}</p>
                    <p class="stat-hint">
                        @if ($summary['peak_shortfall'] <= 0)
                            Sin necesidad de financiamiento
                        @elseif ($summary['covered'])
                            Cubre la necesidad de liquidez
                        @else
                            No alcanza para cubrir la necesidad
                        @endif
                    </p>
                </div>
            </article>
        </section>

        <div class="section-gap" data-tabs>
            <div class="tab-bar" role="tablist">
                <button type="button" class="tab is-active" role="tab" data-tab="weeks" aria-selected="true"><x-icon name="trending-up" /> Flujo por semana</button>
                <button type="button" class="tab" role="tab" data-tab="details" aria-selected="false"><x-icon name="calendar" /> Cuotas del período ({{ $data['details']->count() }})</button>
            </div>

            <section class="card tab-pane" data-panel="weeks" role="tabpanel">
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th class="numeric">Semana</th><th>Desde</th><th>Hasta</th><th class="numeric">Caja inicial</th><th class="numeric">Flujo operativo</th>
                                <th class="numeric">Principal</th><th class="numeric">Interés</th><th class="numeric">Servicio</th><th class="numeric">Caja final</th><th class="numeric">Faltante</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($data['weeks'] as $week)
                                <tr class="{{ $week['shortfall'] > 0 ? 'row-overdue' : '' }}">
                                    <td class="numeric"><strong>{{ $week['week'] }}</strong></td>
                                    <td>@fecha($week['start'])</td>
                                    <td>@fecha($week['end'])</td>
                                    <td class="numeric">{{ $money($week['opening']) }}</td>
                                    <td class="numeric">{{ $money($week['operating']) }}</td>
                                    <td class="numeric">{{ $money($week['principal']) }}</td>
                                    <td class="numeric">{{ $money($week['interest']) }}</td>
                                    <td class="numeric"><strong>{{ $money($week['service']) }}</strong> @if ($week['installments'] > 0)<small>({{ $week['installments'] }})</small>@endif</td>
                                    <td class="numeric {{ $week['closing'] < 0 ? 'is-negative' : '' }}">{{ $money($week['closing']) }}</td>
                                    <td class="numeric {{ $week['shortfall'] > 0 ? 'is-negative' : '' }}">{{ $money($week['shortfall']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="5">TOTAL</td>
                                <td class="numeric">{{ $money($summary['principal']) }}</td>
                                <td class="numeric">{{ $money($summary['interest']) }}</td>
                                <td class="numeric">{{ $money($summary['service']) }}</td>
                                <td class="numeric">{{ $money($summary['closing']) }}</td>
                                <td class="numeric">{{ $money($summary['peak_shortfall']) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </section>

            <section class="card tab-pane" data-panel="details" role="tabpanel" hidden>
                @if ($data['details']->isEmpty())
                    <p class="empty">No hay cuotas en las próximas 13 semanas.</p>
                @else
                    <div class="table-wrapper">
                        <table>
                            <thead>
                                <tr><th class="numeric">Semana</th><th>Vencimiento</th><th>Banco</th><th>Línea</th><th>Sub préstamo</th><th class="numeric">Cuota</th><th class="numeric">Principal</th><th class="numeric">Interés</th><th class="numeric">Total</th></tr>
                            </thead>
                            <tbody>
                                @foreach ($data['details'] as $item)
                                    <tr class="{{ $item['overdue'] ? 'row-overdue' : '' }}">
                                        <td class="numeric">{{ $item['week'] }}</td>
                                        <td>@fecha($item['due']) @if ($item['overdue'])<span class="badge badge-danger">Vencida</span>@endif</td>
                                        <td>{{ $item['bank'] }}</td>
                                        <td>{{ $item['line'] }}</td>
                                        <td><strong>{{ $item['number'] }}</strong></td>
                                        <td class="numeric">{{ $item['installment'] }}</td>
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
        </div>
    @endif
@endsection
