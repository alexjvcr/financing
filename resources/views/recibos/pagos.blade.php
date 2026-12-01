@extends('layouts.dashboard')

@section('title', 'Pagos de recibos')
@section('heading', 'Pagos de recibos')

@section('content')
    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Registrar pago de recibo</h2>
            <a href="{{ route('recibos.index') }}" class="btn"><x-icon name="file-text" /> Ver recibos</a>
        </div>
        <p class="pane-note">Elija la línea de crédito, el sub préstamo y la cuota pendiente de su plan de pagos. Indique además el banco desde el que se realizó el pago y el número de documento.</p>

        @if (count($catalog) === 0)
            <p class="empty">No hay sub préstamos activos con cuotas pendientes.</p>
        @else
            <form method="POST" action="{{ route('recibos.store') }}" class="form-grid" id="payment-form">
                @csrf
                <div class="form-field">
                    <label for="linea_id">Línea de crédito <span class="required">*</span></label>
                    <select id="linea_id" name="linea_id" required></select>
                </div>
                <div class="form-field">
                    <label for="prestamo_id">Sub préstamo <span class="required">*</span></label>
                    <select id="prestamo_id" name="prestamo_id" required></select>
                </div>
                <div class="form-field" id="installment-field">
                    <label for="numero_cuota">Cuota pendiente</label>
                    <select id="numero_cuota" name="numero_cuota"></select>
                </div>
                <div class="form-field">
                    <label for="tipo">Tipo de recibo <span class="required">*</span></label>
                    <select id="tipo" name="tipo" required>
                        @foreach ($types as $type)
                            <option value="{{ $type->value }}" @selected(old('tipo') === $type->value)>{{ $type->code() }}. {{ $type->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-field">
                    <label for="fecha_pago">Fecha de pago <span class="required">*</span></label>
                    <x-date-input name="fecha_pago" :value="old('fecha_pago', today()->toDateString())" required />
                </div>
                <div class="form-field">
                    <label for="banco_id">Banco del pago <span class="required">*</span></label>
                    <select id="banco_id" name="banco_id" required>
                        <option value="">Seleccione un banco</option>
                        @foreach ($banks as $bank)
                            <option value="{{ $bank->id }}" @selected((string) old('banco_id') === (string) $bank->id)>{{ $bank->nombre_banco }} ({{ $bank->moneda }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-field">
                    <label for="numero_documento">Número de documento <span class="required">*</span></label>
                    <input id="numero_documento" type="text" name="numero_documento" maxlength="50" required value="{{ old('numero_documento') }}">
                </div>
                <div class="form-field">
                    <label for="monto_principal">Principal</label>
                    <input id="monto_principal" type="number" step="0.01" min="0" name="monto_principal" value="{{ old('monto_principal') }}">
                </div>
                <div class="form-field">
                    <label for="monto_interes">Interés</label>
                    <input id="monto_interes" type="number" step="0.01" min="0" name="monto_interes" value="{{ old('monto_interes') }}">
                </div>
                <div class="form-field">
                    <label for="monto_otros">Otros rubros (monto)</label>
                    <input id="monto_otros" type="number" step="0.01" min="0" name="monto_otros" value="{{ old('monto_otros') }}">
                </div>
                <div class="form-field">
                    <label for="tipo_pago_otros_id">Tipo de otros rubros</label>
                    <select id="tipo_pago_otros_id" name="tipo_pago_otros_id">
                        @foreach ($otherTypes as $otherType)
                            <option value="{{ $otherType->id }}" @selected((string) old('tipo_pago_otros_id') === (string) $otherType->id)>{{ $otherType->codigo }} · {{ $otherType->nombre }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-field">
                    <label for="descripcion_otros">Detalle de otros rubros</label>
                    <input id="descripcion_otros" type="text" name="descripcion_otros" maxlength="255" value="{{ old('descripcion_otros') }}">
                </div>
                <div class="form-field">
                    <label for="observaciones">Observaciones</label>
                    <input id="observaciones" type="text" name="observaciones" maxlength="255" value="{{ old('observaciones') }}">
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary btn-lg"><x-icon name="check" /> Registrar pago</button>
                </div>
            </form>
        @endif
    </section>

    @if (count($catalog) > 0)
        <script>
            (() => {
                const catalog = @json($catalog);
                const quoteUrl = @json(route('prestamos.cotizacion', '__ID__'));
                const previous = @json(['linea' => old('linea_id'), 'prestamo' => old('prestamo_id'), 'cuota' => old('numero_cuota')]);

                const form = document.getElementById('payment-form');
                const line = form.querySelector('#linea_id');
                const loan = form.querySelector('#prestamo_id');
                const installment = form.querySelector('#numero_cuota');
                const installmentField = form.querySelector('#installment-field');
                const type = form.querySelector('#tipo');
                const date = form.querySelector('#fecha_pago');
                const bank = form.querySelector('#banco_id');
                const principal = form.querySelector('#monto_principal');
                const interest = form.querySelector('#monto_interes');

                const money = (value) => Number(value).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                const fill = (select, placeholder, items) => {
                    select.innerHTML = '';
                    select.append(new Option(placeholder, ''));
                    items.forEach(({ value, label, disabled }) => {
                        const option = new Option(label, value);
                        option.disabled = Boolean(disabled);
                        select.append(option);
                    });
                };

                const currentLine = () => catalog.find((item) => String(item.id) === line.value);
                const currentLoan = () => currentLine()?.loans.find((item) => String(item.id) === loan.value);
                const currentInstallment = () => currentLoan()?.installments.find((item) => String(item.number) === installment.value);
                const usesInstallment = () => ['CUOTA_COMPLETA', 'PARCIAL_INTERES'].includes(type.value);

                const loadInstallments = (selected) => {
                    const installments = currentLoan()?.installments ?? [];
                    fill(installment, 'Seleccione una cuota', installments.map((item) => ({
                        value: item.number,
                        label: `Cuota ${item.number} · ${item.date} · ${money(item.principal + item.interest)}${item.overdue ? ' · vencida' : ''}${item.payable ? '' : ' (pague primero la anterior)'}`,
                        disabled: ! item.payable,
                    })));
                    installment.value = selected ?? (installments[0]?.number ?? '');
                };

                const loadLoans = (selected) => {
                    const loans = currentLine()?.loans ?? [];
                    fill(loan, 'Seleccione un sub préstamo', loans.map((item) => ({
                        value: item.id,
                        label: `${item.number} · saldo ${money(item.balance)}`,
                    })));
                    loan.value = selected ?? (loans.length === 1 ? loans[0].id : '');
                    loadInstallments(null);
                };

                const applyAmounts = async () => {
                    installmentField.hidden = ! usesInstallment();
                    installment.required = usesInstallment();
                    const row = currentInstallment();

                    if (type.value === 'CUOTA_COMPLETA' && row) {
                        principal.value = row.principal.toFixed(2);
                        interest.value = row.interest.toFixed(2);
                    } else if (type.value === 'PARCIAL_INTERES' && row) {
                        principal.value = '0';
                        interest.value = row.interest.toFixed(2);
                    } else if (['SOLO_PRINCIPAL', 'ADELANTO_CUOTA'].includes(type.value)) {
                        interest.value = '0';
                    } else if (type.value === 'CANCELACION_TOTAL' && loan.value && window.dateFormat.toIso(date.value)) {
                        const response = await fetch(`${quoteUrl.replace('__ID__', loan.value)}?fecha=${window.dateFormat.toIso(date.value)}`, { headers: { Accept: 'application/json' } });
                        if (response.ok) {
                            const quote = await response.json();
                            principal.value = quote.principal.toFixed(2);
                            interest.value = quote.interest.toFixed(2);
                        }
                    }
                };

                fill(line, 'Seleccione una línea', catalog.map((item) => ({ value: item.id, label: item.name })));
                line.value = previous.linea ?? (catalog.length === 1 ? catalog[0].id : '');
                loadLoans(previous.prestamo);
                if (previous.cuota) {
                    installment.value = previous.cuota;
                }
                installmentField.hidden = ! usesInstallment();
                installment.required = usesInstallment();
                if (! previous.prestamo) {
                    applyAmounts();
                }

                line.addEventListener('change', () => {
                    loadLoans(null);
                    if (currentLine()?.bankId) {
                        bank.value = currentLine().bankId;
                    }
                    applyAmounts();
                });
                loan.addEventListener('change', () => {
                    loadInstallments(null);
                    applyAmounts();
                });
                installment.addEventListener('change', applyAmounts);
                type.addEventListener('change', applyAmounts);
                date.addEventListener('change', () => type.value === 'CANCELACION_TOTAL' && applyAmounts());
            })();
        </script>
    @endif
@endsection
