@extends('layouts.dashboard')

@section('title', $report->title())
@section('heading', $report->title())

@section('content')
    @php
        $currency = $filters['currency'];
        $cycle = $data['cycle'];
        $wc = $data['working_capital'];
        $financing = $data['financing'];
        $coverage = $data['coverage'];
        $money = fn ($value) => $value === null ? '—' : number_format($value, 2);
        $days = fn ($value) => number_format($value, 1);
        $excelUrl = route('reportes.excel', [
            'slug' => $report->slug(),
            'moneda' => $currency,
            'ventas_diarias' => $filters['daily_sales'],
            'costo_diario' => $filters['daily_cost'],
            'dio' => $filters['dio'],
            'dso' => $filters['dso'],
            'dpo' => $filters['dpo'],
        ]);
        $badges = ['Urgente' => 'badge-danger', 'Importante' => 'badge-info', 'Informativo' => 'badge-neutral'];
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
                <label for="ventas_diarias">Ventas diarias</label>
                <input id="ventas_diarias" type="number" step="0.01" min="0" name="ventas_diarias" value="{{ $filters['daily_sales'] }}">
            </div>
            <div class="search-field search-field-small">
                <label for="costo_diario">Costo de ventas diario</label>
                <input id="costo_diario" type="number" step="0.01" min="0" name="costo_diario" value="{{ $filters['daily_cost'] }}">
            </div>
            <div class="search-field search-field-small">
                <label for="dio">Días de inventario (DIO)</label>
                <input id="dio" type="number" step="0.1" min="0" name="dio" value="{{ $filters['dio'] }}">
            </div>
            <div class="search-field search-field-small">
                <label for="dso">Días de cobro (DSO)</label>
                <input id="dso" type="number" step="0.1" min="0" name="dso" value="{{ $filters['dso'] }}">
            </div>
            <div class="search-field search-field-small">
                <label for="dpo">Días de pago (DPO)</label>
                <input id="dpo" type="number" step="0.1" min="0" name="dpo" value="{{ $filters['dpo'] }}">
            </div>
            <div class="search-actions">
                <button type="submit" class="btn btn-primary"><x-icon name="search" /> Calcular</button>
                <a href="{{ route('reportes.show', $report->slug()) }}" class="btn"><x-icon name="x" /> Limpiar</a>
            </div>
        </form>
        <p class="pane-note">Ciclo de conversión = días de inventario + días de cobro − días de pago. Estos datos son supuestos que usted indica y no se guardan; la deuda sale de los planes de pago. Las líneas que financian el ciclo son las REVOLVENTE y SOBREGIRO de la moneda elegida.</p>
    </section>

    @if ($currency === null)
        <section class="card"><p class="empty">No hay líneas de crédito activas.</p></section>
    @else
        @unless ($data['has_inputs'])
            <p class="alert alert-error" role="status">Indique las ventas diarias y el costo de ventas diario para calcular el capital de trabajo requerido.</p>
        @endunless

        <section class="stat-grid" aria-label="Ciclo de conversión de efectivo">
            <article class="card stat">
                <span class="stat-icon"><x-icon name="clock" /></span>
                <div>
                    <p class="stat-label">Ciclo de conversión</p>
                    <p class="stat-value">{{ $days($cycle['days']) }} días</p>
                    <p class="stat-hint">DIO {{ $days($cycle['dio']) }} + DSO {{ $days($cycle['dso']) }} − DPO {{ $days($cycle['dpo']) }}</p>
                </div>
            </article>
            <article class="card stat">
                <span class="stat-icon"><x-icon name="banknote" /></span>
                <div>
                    <p class="stat-label">Capital de trabajo requerido</p>
                    <p class="stat-value">{{ $money($wc['required']) }}</p>
                    <p class="stat-hint">Inventario {{ $money($wc['inventory']) }} + cobrar {{ $money($wc['receivables']) }} − pagar {{ $money($wc['payables']) }}</p>
                </div>
            </article>
            <article class="card stat">
                <span class="stat-icon"><x-icon name="layers" /></span>
                <div>
                    <p class="stat-label">Cupo de las líneas ({{ $financing['lines_count'] }})</p>
                    <p class="stat-value">{{ $money($financing['limit']) }}</p>
                    <p class="stat-hint">Saldo {{ $money($financing['balance']) }} · disponible {{ $money($financing['available']) }}</p>
                </div>
            </article>
            <article class="card stat {{ $data['has_inputs'] && $financing['lines_count'] > 0 && ! $coverage['covered'] ? 'stat-danger' : '' }}">
                <span class="stat-icon"><x-icon name="activity" /></span>
                <div>
                    <p class="stat-label">Holgura del cupo</p>
                    <p class="stat-value">{{ $money($coverage['headroom']) }}</p>
                    <p class="stat-hint">{{ $coverage['covered'] ? 'El cupo cubre el capital de trabajo' : 'El cupo no alcanza' }} · financiado con líneas: {{ $coverage['financed_share'] === null ? '—' : number_format($coverage['financed_share'], 1).' %' }}</p>
                </div>
            </article>
            <article class="card stat">
                <span class="stat-icon"><x-icon name="percent" /></span>
                <div>
                    <p class="stat-label">Costo financiero del ciclo</p>
                    <p class="stat-value">{{ $money($coverage['annual_cost']) }} / año</p>
                    <p class="stat-hint">Tasa {{ number_format($financing['rate'], 2) }} % · {{ $money($coverage['monthly_cost']) }} / mes · {{ $money($coverage['daily_cost']) }} / día</p>
                </div>
            </article>
            <article class="card stat">
                <span class="stat-icon"><x-icon name="trending-up" /></span>
                <div>
                    <p class="stat-label">Ahorro por día menos de ciclo</p>
                    <p class="stat-value">{{ $money($coverage['saving_per_dso_day']) }} / año</p>
                    <p class="stat-hint">Por cada día menos de cobro · de inventario: {{ $money($coverage['saving_per_dio_day']) }}</p>
                </div>
            </article>
        </section>

        <div class="section-gap" data-tabs>
            <div class="tab-bar" role="tablist">
                <button type="button" class="tab is-active" role="tab" data-tab="lines" aria-selected="true"><x-icon name="layers" /> Líneas que financian ({{ $data['lines']->count() }})</button>
                <button type="button" class="tab" role="tab" data-tab="sensitivity" aria-selected="false"><x-icon name="trending-up" /> Sensibilidad</button>
                <button type="button" class="tab" role="tab" data-tab="alerts" aria-selected="false"><x-icon name="alert" /> Alertas ({{ $data['alerts']->count() }})</button>
            </div>

            <section class="card tab-pane" data-panel="lines" role="tabpanel">
                @if ($data['lines']->isEmpty())
                    <p class="empty">No hay líneas REVOLVENTE o SOBREGIRO activas en {{ $currency }}.</p>
                @else
                    <div class="table-wrapper">
                        <table>
                            <thead>
                                <tr><th>Banco</th><th>Línea</th><th>Tipo</th><th class="numeric">Límite</th><th class="numeric">Capital de trabajo</th><th class="numeric">Saldo</th><th class="numeric">Disponible</th><th class="numeric">% uso</th><th class="numeric">Tasa pond.</th></tr>
                            </thead>
                            <tbody>
                                @foreach ($data['lines'] as $line)
                                    <tr>
                                        <td>{{ $line['bank'] }}</td>
                                        <td><strong>{{ $line['line'] }}</strong></td>
                                        <td>{{ $line['type'] }}</td>
                                        <td class="numeric">{{ $money($line['limit']) }}</td>
                                        <td class="numeric">{{ $money($line['working_capital']) }}</td>
                                        <td class="numeric">{{ $money($line['balance']) }}</td>
                                        <td class="numeric">{{ $money($line['available']) }}</td>
                                        <td class="numeric {{ $line['utilization'] >= 80 ? 'is-negative' : '' }}">{{ number_format($line['utilization'], 1) }} %</td>
                                        <td class="numeric">{{ number_format($line['rate'], 2) }} %</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section class="card tab-pane" data-panel="sensitivity" role="tabpanel" hidden>
                <p class="pane-note">Qué pasa si los días de cobro suben o bajan: cada día adicional inmoviliza un día de ventas.</p>
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr><th class="numeric">Cambio en días de cobro</th><th class="numeric">Ciclo (días)</th><th class="numeric">Capital de trabajo</th><th class="numeric">Costo financiero anual</th><th class="numeric">Holgura del cupo</th><th>Cubierto</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($data['sensitivity'] as $row)
                                <tr class="{{ $row['delta'] === 0 ? 'row-highlight' : '' }}">
                                    <td class="numeric">{{ $row['delta'] > 0 ? '+' : '' }}{{ $row['delta'] }}</td>
                                    <td class="numeric">{{ $days($row['cycle']) }}</td>
                                    <td class="numeric">{{ $money($row['required']) }}</td>
                                    <td class="numeric">{{ $money($row['annual_cost']) }}</td>
                                    <td class="numeric {{ $row['headroom'] < 0 ? 'is-negative' : '' }}">{{ $money($row['headroom']) }}</td>
                                    <td><span class="badge {{ $row['covered'] ? 'badge-success' : 'badge-danger' }}">{{ $row['covered'] ? 'Sí' : 'No' }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="card tab-pane" data-panel="alerts" role="tabpanel" hidden>
                @forelse ($data['alerts'] as $alert)
                    <p class="guidance-item"><span class="badge {{ $badges[$alert['label']] }}">{{ $alert['label'] }}</span> {{ $alert['text'] }}</p>
                @empty
                    <p class="empty">Sin alertas: el cupo cubre el capital de trabajo y la utilización es moderada.</p>
                @endforelse
            </section>
        </div>
    @endif
@endsection
