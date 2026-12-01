<?php

/*
Author: ragul-onemodo
Created: 2026-12-01 15:26:34 Asia/Calcutta (UTC+05:30)
*/

namespace App\Http\Controllers\QC;

use App\Http\Controllers\Concerns\AuthorizesModule;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\QC\QcSample;
use App\Models\QC\QcTestType;
use App\Services\PlantContextService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class QCRawMaterialSampleController extends Controller
{
    use AuthorizesModule;

    protected string $module = 'QC_SAMPLE';

    private function options(int $plantId)
    {
        return QcTestType::query()->where('is_active', true)
            ->where(fn ($q) => $q->where('plant_id', $plantId)->orWhereNull('plant_id'))
            ->whereIn('category', ['Raw Material', 'Aggregate', 'Cement', 'Water', 'Admixture'])
            ->with(['materialMappings' => fn ($q) => $q->where('is_active', true)
                ->where(fn ($q) => $q->where('plant_id', $plantId)->orWhereNull('plant_id'))])
            ->orderBy('name')->get(['id', 'name', 'material_type', 'grid_config'])
            ->map(fn ($type) => [
                'id' => $type->id, 'name' => $type->name, 'material_name' => $type->material_type,
                'unit' => $type->grid_config['unit'] ?? '',
                'product_ids' => $type->materialMappings->pluck('material_id')
                    ->push($type->grid_config['product_id'] ?? null)->filter()->map(fn ($id) => (int) $id)->unique()->values(),
            ]);
    }

    public function create(PlantContextService $context)
    {
        $this->authorizeModule('create');
        $this->authorizeModule('create', 'QC_TEST');
        $plant = $context->requirePlantId();

        return Inertia::render('Quality/Samples/RawMaterial', [
            'products' => Product::where('plant_id', $plant)->where('is_service', 0)
                ->orderBy('title')->get(['id', 'title'])->map->only(['id', 'title']),
            'testTypes' => $this->options($plant),
        ]);
    }

    public function store(Request $request, PlantContextService $context)
    {
        $this->authorizeModule('create');
        $this->authorizeModule('create', 'QC_TEST');
        $plant = $context->requirePlantId();
        $data = $request->validate([
            'material_id' => ['required', 'integer', Rule::exists('mm_products', 'id')->where('plant_id', $plant)->where('is_service', 0)->whereNull('deleted_at')],
            'sample_date' => 'required|date',
            'lot_reference' => 'required|string|max:150',
            'remarks' => 'nullable|string|max:2000',
            'test_type_ids' => 'required|array|min:1|max:100',
            'test_type_ids.*' => 'required|integer|distinct',
        ]);

        return DB::transaction(function () use ($plant, $data) {
            $product = Product::where('plant_id', $plant)->findOrFail($data['material_id']);
            $available = $this->options($plant)->filter(fn ($type) => $type['product_ids']->contains($product->id)
                || ($type['product_ids']->isEmpty() && $type['material_name'] === $product->title))->keyBy('id');
            if (collect($data['test_type_ids'])->diff($available->keys())->isNotEmpty()) {
                throw ValidationException::withMessages(['test_type_ids' => 'Select active tests configured for this product.']);
            }
            $sample = QcSample::create([
                'plant_id' => $plant, 'material_id' => $product->id, 'sample_date' => $data['sample_date'],
                'sample_no' => 'RM-'.Str::ulid(), 'source_location' => $data['lot_reference'],
                'remarks' => $data['remarks'] ?? null, 'sampled_by' => auth()->id(),
                'specimen_size' => '', 'specimen_count' => 0,
                'status' => 'pending_test', 'created_by' => auth()->id(),
            ]);
            foreach ($data['test_type_ids'] as $typeId) {
                $test = $sample->tests()->create([
                    'plant_id' => $plant, 'test_type_id' => $typeId, 'test_no' => "RM-{$sample->id}-{$typeId}",
                    'unit' => $available[$typeId]['unit'], 'scheduled_date' => $sample->sample_date, 'overall_status' => 'pending',
                    'approval_status' => 'draft', 'created_by' => auth()->id(),
                ]);
                $first ??= $test;
            }
            return redirect()->route('quality.tests.execute', $first)->with('success', "Material sample {$sample->sample_no} registered.");
        });
    }
}
