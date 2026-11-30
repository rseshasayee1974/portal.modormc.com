<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 08:08:07 Asia/Calcutta (UTC+05:30)
*/

namespace App\Http\Controllers\QC;

use App\Http\Controllers\Concerns\AuthorizesModule;
use App\Http\Controllers\Controller;
use App\Models\Dispatch;
use App\Models\QC\QcSample;
use App\Services\PlantContextService;
use App\Services\QC\SamplingFrequencyService;
use App\Services\QC\SpecimenCastingService;
use Barryvdh\DomPDF\Facade\Pdf;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Hardened concrete testing – sampling and casting helpers for samples.
 */
class QCHardenedSampleController extends Controller
{
    use AuthorizesModule;

    protected string $module = 'QC_SAMPLE';

    /**
     * IS 456 cl 15.2.2 sampling requirement for the pour a dispatch belongs to.
     */
    public function requirement(Request $request, SamplingFrequencyService $service)
    {
        $this->authorizeModule('menu');
        $plantId = app(PlantContextService::class)->requirePlantId();

        $data = $request->validate([
            'dispatch_id' => ['required', 'integer', Rule::exists('mm_dispatches', 'id')->where('plant_id', $plantId)->whereNull('deleted_at')],
        ]);

        $dispatch = Dispatch::where('plant_id', $plantId)->findOrFail($data['dispatch_id']);

        return response()->json($service->requirementForDispatch($dispatch));
    }

    /**
     * Printable QR labels for every cast specimen of a sample.
     */
    public function labels(QcSample $sample, SpecimenCastingService $casting)
    {
        $this->authorizeModule('menu');
        abort_unless((int) $sample->plant_id === app(PlantContextService::class)->requirePlantId(), 404);

        // Older samples may not have codes yet; registering is idempotent.
        $casting->castSample($sample);

        $sample->load([
            'concreteGrade:id,name', 'customer:id,legal_name', 'plant:id,name,code',
            'tests' => fn ($q) => $q->orderBy('age_days'),
            'tests.sets' => fn ($q) => $q->orderBy('set_number'),
            'tests.sets.specimens' => fn ($q) => $q->whereNotNull('specimen_code')->orderBy('specimen_index'),
        ]);

        $writer = new Writer(new GDLibRenderer(180, 1));
        $labels = [];
        foreach ($sample->tests as $test) {
            foreach ($test->sets as $set) {
                foreach ($set->specimens as $specimen) {
                    $labels[] = [
                        'code' => $specimen->specimen_code,
                        'qr' => 'data:image/png;base64,'.base64_encode($writer->writeString($specimen->specimen_code)),
                        'age' => $set->age_label ?: ($set->age_days.' Days'),
                        'cast_on' => optional($set->casting_date ?? $sample->sample_date)->format('d-m-Y'),
                        'test_on' => optional($set->scheduled_testing_date)->format('d-m-Y'),
                        'specimen_no' => $specimen->identification_mark ?: $specimen->specimen_index,
                    ];
                }
            }
        }

        abort_if(empty($labels), 404, 'This sample has no cube specimens to label.');

        $pdf = Pdf::loadView('pdfs.qc.specimen_labels', [
            'sample' => $sample,
            'labels' => $labels,
        ])->setPaper('a4');

        return $pdf->stream('specimen-labels-'.preg_replace('/[^A-Za-z0-9_-]/', '-', (string) $sample->sample_no).'.pdf');
    }
}
