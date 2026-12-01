<?php

namespace App\Http\Controllers;

use App\Reports\Report;
use App\Reports\ReportCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportController extends Controller
{
    private const XLSX_MIME = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    /**
     * Índice de los reportes a los que el usuario tiene acceso.
     */
    public function index(Request $request): View
    {
        $reports = array_values(array_filter(
            ReportCatalog::menu(),
            fn (array $report): bool => $request->user()->hasPermission('reportes.'.$report['slug']),
        ));

        abort_if($reports === [], 403, 'No tiene acceso a ningún reporte. Solicite el acceso a un administrador.');

        return view('reportes.index', ['reports' => $reports]);
    }

    public function show(Request $request, string $slug): View
    {
        $report = $this->report($request, $slug);
        $filters = $report->filters($request->query());

        return view($report->view(), [
            'report' => $report,
            'filters' => $filters,
            'data' => $report->build($filters),
        ]);
    }

    public function download(Request $request, string $slug): BinaryFileResponse
    {
        $report = $this->report($request, $slug);
        $data = $report->build($report->filters($request->query()));

        // Dentro de storage para que el grupo de aplicaciones de IIS siempre pueda escribirlo.
        $directory = storage_path('app/tmp');
        File::ensureDirectoryExists($directory);
        $path = tempnam($directory, 'rpt');
        rename($path, $path .= '.xlsx');

        $report->workbook($data)->save($path);

        return response()
            ->download($path, $report->fileName($data), ['Content-Type' => self::XLSX_MIME])
            ->deleteFileAfterSend();
    }

    private function report(Request $request, string $slug): Report
    {
        $report = ReportCatalog::find($slug) ?? abort(404);

        abort_unless($request->user()->hasPermission('reportes.'.$slug), 403, 'No tiene acceso a este reporte. Solicite el acceso a un administrador.');

        return $report;
    }
}
