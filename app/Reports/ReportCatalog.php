<?php

namespace App\Reports;

/**
 * Registro de los reportes: los que están listos y los anunciados como "Pronto".
 */
final class ReportCatalog
{
    /**
     * Reportes que están listos.
     *
     * @var array<int, class-string<Report>>
     */
    private const AVAILABLE = [
        DebtPositionReport::class,
        CashFlowReport::class,
        AccountStatementReport::class,
        MaturityAlertsReport::class,
        CashConversionCycleReport::class,
    ];

    /**
     * Reportes anunciados en el menú que aún no se han construido.
     *
     * @var array<int, array{slug: string, title: string, description: string, icon: string}>
     */
    private const PLANNED = [];

    /**
     * @return array<string, Report>
     */
    public static function available(): array
    {
        $reports = [];

        foreach (self::AVAILABLE as $class) {
            $report = app($class);
            $reports[$report->slug()] = $report;
        }

        return $reports;
    }

    public static function find(string $slug): ?Report
    {
        return self::available()[$slug] ?? null;
    }

    /**
     * Todos los reportes para el menú y la página de reportes, primero los que están listos.
     *
     * @return array<int, array{slug: string, title: string, description: string, icon: string, available: bool}>
     */
    public static function menu(): array
    {
        $items = [];

        foreach (self::available() as $report) {
            $items[] = [
                'slug' => $report->slug(),
                'title' => $report->title(),
                'description' => $report->description(),
                'icon' => $report->icon(),
                'available' => true,
            ];
        }

        foreach (self::PLANNED as $planned) {
            $items[] = $planned + ['available' => false];
        }

        return $items;
    }
}
