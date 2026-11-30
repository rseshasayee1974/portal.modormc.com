<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 11:29:10 Asia/Calcutta (UTC+05:30)
*/

namespace App\Http\Controllers\QC;

use App\Exports\QC\HardenedReportExport;
use App\Http\Controllers\Concerns\AuthorizesModule;
use App\Http\Controllers\Controller;
use App\Models\ConcreteGrade;
use App\Services\PlantContextService;
use App\Services\QC\Hardened\HardenedReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Hardened concrete testing reports (QC_REPORT.VIEW to view, QC_REPORT.EXPORT to download).
 */
class QCHardenedReportController extends Controller
{
    use AuthorizesModule;

    protected string $module = 'QC_REPORT';

    public function index(Request $request, HardenedReportService $reports)
    {
        $this->authorizeModule('menu');
        [$plantId, $report, $filters] = $this->resolve($request);

        return Inertia::render('Quality/Hardened/Reports', [
            'reports' => collect(HardenedReportService::REPORTS)->map(fn ($label, $key) => compact('key', 'label'))->values(),
            'report' => $reports->build($report, $plantId, $filters),
            'filters' => $filters + ['report' => $report],
            'grades' => ConcreteGrade::where('plant_id', $plantId)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function export(Request $request, HardenedReportService $reports)
    {
        $this->authorizeModule('export');
        [$plantId, $report, $filters] = $this->resolve($request);

        $built = $reports->build($report, $plantId, $filters);
        $path = tempnam(sys_get_temp_dir(), 'qc-report-');
        (new HardenedReportExport($built, [
            'Period '.$filters['from'].' to '.$filters['to'],
            isset($filters['grade_id']) ? 'Grade '.ConcreteGrade::whereKey($filters['grade_id'])->value('name') : null,
            'Generated '.now()->format('Y-m-d H:i'),
        ]))->export($path);

        return response()->download($path, str_replace('_', '-', $report).'-'.now()->format('Ymd-His').'.xlsx')->deleteFileAfterSend(true);
    }

    /**
     * @return array{0: int, 1: string, 2: array}
     */
    private function resolve(Request $request): array
    {
        $plantId = app(PlantContextService::class)->requirePlantId();
        $data = $request->validate([
            'report' => ['nullable', Rule::in(array_keys(HardenedReportService::REPORTS))],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'grade_id' => ['nullable', 'integer', Rule::exists('mm_concrete_grades', 'id')->where('plant_id', $plantId)],
        ]);

        $filters = [
            'from' => Carbon::parse($data['from'] ?? now()->subDays(30))->toDateString(),
            'to' => Carbon::parse($data['to'] ?? now())->toDateString(),
        ];
        if (!empty($data['grade_id'])) {
            $filters['grade_id'] = (int) $data['grade_id'];
        }

        return [$plantId, $data['report'] ?? 'cube_register', $filters];
    }
}
