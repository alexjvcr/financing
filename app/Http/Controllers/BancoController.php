<?php

namespace App\Http\Controllers;

use App\Models\Banco;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class BancoController extends CatalogController
{
    protected function model(): string
    {
        return Banco::class;
    }

    protected function title(): string
    {
        return 'Bancos';
    }

    protected function singular(): string
    {
        return 'Banco';
    }

    protected function routeBase(): string
    {
        return 'bancos';
    }

    protected function columns(): array
    {
        return [
            'Banco' => fn (Banco $banco): string => $banco->nombre_banco,
            'Código' => fn (Banco $banco): string => $banco->codigo_banco ?? '—',
            'Moneda' => fn (Banco $banco): string => $banco->moneda,
            'Líneas' => fn (Banco $banco): int => $banco->lineas()->count(),
        ];
    }

    protected function fields(): array
    {
        return [
            'nombre_banco' => ['label' => 'Nombre del banco', 'type' => 'text'],
            'codigo_banco' => ['label' => 'Código del banco', 'type' => 'text', 'maxlength' => 20, 'required' => false, 'hint' => 'Hasta 20 caracteres.'],
            'moneda' => ['label' => 'Moneda', 'type' => 'select', 'options' => array_combine(Banco::CURRENCIES, Banco::CURRENCIES)],
        ];
    }

    protected function rules(?Model $record): array
    {
        return [
            'nombre_banco' => ['required', 'string', 'max:255'],
            'codigo_banco' => ['nullable', 'string', 'max:20'],
            'moneda' => ['required', Rule::in(Banco::CURRENCIES)],
        ];
    }

    protected function searchColumns(): array
    {
        return ['nombre_banco', 'codigo_banco'];
    }

    protected function deletionBlockers(Model $record): array
    {
        $blockers = [];

        $lines = $record->lineas()->count();
        if ($lines > 0) {
            $blockers[] = "tiene {$lines} línea(s) de crédito asociada(s).";
        }

        $receipts = $record->recibos()->count();
        if ($receipts > 0) {
            $blockers[] = "tiene {$receipts} recibo(s) pagado(s) desde este banco.";
        }

        return $blockers;
    }
}
