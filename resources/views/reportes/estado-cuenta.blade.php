@extends('layouts.dashboard')

@section('title', $report->title())
@section('heading', $report->title())

@section('content')
    @php
        $loan = $data['loan'];
        $money = fn ($value) => $value === null ? '—' : number_format($value, 2);
        $excelUrl = route('reportes.excel', ['slug' => $report->slug(), 'prestamo' => $filters['loan_id']]);
    @endphp

    <div class="page-actions">
        <a href="{{ route('reportes.index') }}" class="btn btn-soft-primary"><x-icon name="arrow-left" /> Reportes</a>
        @if ($loan)
            <a href="{{ $excelUrl }}" class="btn btn-primary"><x-icon name="file-text" /> Descargar Excel</a>
        @endif
    </div>

    <section class="card search-box">
        <h2 class="card-title"><x-icon name="search" /> Sub préstamo</h2>
        <form method="GET" action="{{ route('reportes.show', $report->slug()) }}" class="search-form">
            <div class="search-field">
                <label for="prestamo">Sub préstamo</label>
                <select id="prestamo" name="prestamo" required>
                    <option value="">Seleccione un sub préstamo</option>
                    @foreach ($data['loans'] as $option)
                        <option value="{{ $option['id'] }}" @selected($filters['loan_id'] === $option['id'])>{{ $option['label'] }}</option>
                    @endforeach
                </select>
            </div>
            <div class="search-field search-field-small">
                <label>Fecha de corte</label>
                <p class="report-date">@fecha($data['as_of'])</p>
            </div>
            <div class="search-actions">
                <button type="submit" class="btn btn-primary"><x-icon name="search" /> Ver estado de cuenta</button>
            </div>
        </form>
    </section>

    @if (! $loan)
        <section class="card"><p class="empty">Seleccione un sub préstamo para ver su estado de cuenta.</p></section>
    @else
        <section class="stat-grid" aria-label="Resumen del sub préstamo">
            <article class="card stat">
                <span class="stat-icon"><x-icon name="banknote" /></span>
                <div>
                    <p class="stat-label">Saldo de principal</p>
                    <p class="stat-value">{{ $money($loan['balance']) }} {{ $loan['currency'] }}</p>
                    <p class="stat-hint">Original {{ $money($loan['original']) }} · {{ $loan['status'] }}</p>
                </div>
            </article>
            <article class="card stat">
                <span class="stat-icon"><x-icon name="dollar" /></span>
                <div>
                    <p class="stat-label">Pagado a la fecha</p>
                    <p class="stat-value">{{ $money($loan['paid_principal'] + $loan['paid_interest'] + $loan['paid_other']) }}</p>
                    <p class="stat-hint">Principal {{ $money($loan['paid_principal']) }} · interés {{ $money($loan['paid_interest']) }} · otros {{ $money($loan['paid_other']) }}</p>
                </div>
            </article>
            <article class="card stat">
                <span class="stat-icon"><x-icon name="percent" /></span>
                <div>
                    <p class="stat-label">Tasa anual vigente</p>
                    <p class="stat-value">{{ number_format($loan['rate'], 2) }} %</p>
                    <p class="stat-hint">{{ $loan['bank'] }} · {{ $loan['line'] }}</p>
                </div>
            </article>
            <article class="card stat">
                <span class="stat-icon"><x-icon name="calendar" /></span>
                <div>
                    <p class="stat-label">Próxima cuota</p>
                    <p class="stat-value">{{ $loan['next_due'] ? $money($loan['next_amount']) : '—' }}</p>
                    <p class="stat-hint">@if ($loan['next_due'])@fecha($loan['next_due'])@else Sin cuotas pendientes @endif · vence @if ($loan['maturity'])@fecha($loan['maturity'])@else — @endif</p>
                </div>
            </article>
            <article class="card stat {{ $loan['overdue_count'] > 0 ? 'stat-danger' : '' }}">
                <span class="stat-icon"><x-icon name="alert" /></span>
                <div>
                    <p class="stat-label">Cuotas vencidas</p>
                    <p class="stat-value">{{ $loan['overdue_count'] }}</p>
                    <p class="stat-hint">{{ $money($loan['overdue_amount']) }} pendientes</p>
                </div>
            </article>
        </section>

        <div class="section-gap" data-tabs>
            <div class="tab-bar" role="tablist">
                <button type="button" class="tab is-active" role="tab" data-tab="movements" aria-selected="true"><x-icon name="dollar" /> Movimientos ({{ $data['movements']->count() }})</button>
                <button type="button" class="tab" role="tab" data-tab="plan" aria-selected="false"><x-icon name="calendar" /> Plan de pagos ({{ $data['plan']->count() }})</button>
            </div>

            <section class="card tab-pane" data-panel="movements" role="tabpanel">
                <p class="pane-note">Los recibos anulados no afectan el saldo de principal.</p>
                @if ($data['movements']->isEmpty())
                    <p class="empty">Aún no hay recibos.</p>
                @else
                    <div class="table-wrapper">
                        <table>
                            <thead>
                                <tr><th>Fecha de pago</th><th>Recibo</th><th>Tipo</th><th class="numeric">Cuota</th><th>Banco del pago</th><th>Documento</th><th class="numeric">Principal</th><th class="numeric">Interés</th><th class="numeric">Otros</th><th class="numeric">Total</th><th class="numeric">Saldo</th><th>Estado</th></tr>
                            </thead>
                            <tbody>
                                @foreach ($data['movements'] as $movement)
                                    <tr class="{{ $movement['active'] ? '' : 'row-voided' }}">
                                        <td>@fecha($movement['date'])</td>
                                        <td>#{{ $movement['id'] }}</td>
                                        <td>{{ $movement['type'] }}</td>
                                        <td class="numeric">{{ $movement['installment'] ?? '—' }}</td>
                                        <td>{{ $movement['bank'] ?? '—' }}</td>
                                        <td>{{ $movement['document'] ?? '—' }}</td>
                                        <td class="numeric">{{ $money($movement['principal']) }}</td>
                                        <td class="numeric">{{ $money($movement['interest']) }}</td>
                                        <td class="numeric">{{ $money($movement['other']) }}</td>
                                        <td class="numeric"><strong>{{ $money($movement['total']) }}</strong></td>
                                        <td class="numeric">{{ $money($movement['balance_after']) }}</td>
                                        <td><span class="badge {{ $movement['active'] ? 'badge-success' : 'badge-neutral' }}">{{ $movement['status'] }}</span></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section class="card tab-pane" data-panel="plan" role="tabpanel" hidden>
                @if ($loan['conditions'])
                    <p class="pane-note"><strong>Cálculo:</strong> {{ $loan['conditions'] }}</p>
                @endif
                <div class="table-wrapper table-scroll">
                    <table>
                        <thead>
                            <tr><th>#</th><th>Fecha</th><th>Movimiento</th><th class="numeric">Tasa</th><th class="numeric">Principal</th><th class="numeric">Interés</th><th class="numeric">Total</th><th class="numeric">Saldo</th><th>Estado</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($data['plan'] as $row)
                                <tr class="{{ $row['overdue'] ? 'row-overdue' : '' }}">
                                    <td>{{ $row['number'] ?? '' }}</td>
                                    <td>@fecha($row['date'])</td>
                                    <td>{{ $row['movement'] }}</td>
                                    <td class="numeric">{{ number_format($row['rate'], 2) }}%</td>
                                    <td class="numeric">{{ $money($row['principal']) }}</td>
                                    <td class="numeric">{{ $money($row['interest']) }}</td>
                                    <td class="numeric">{{ $money($row['total']) }}</td>
                                    <td class="numeric">{{ $money($row['balance']) }}</td>
                                    <td><span class="badge {{ $row['badge'] }}">{{ $row['status'] }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    @endif
@endsection
