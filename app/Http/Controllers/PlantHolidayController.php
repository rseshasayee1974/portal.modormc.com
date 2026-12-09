<?php

/*
Author: ragul-onemodo
Created: 2026-12-08 17:33:23 Asia/Calcutta (UTC+05:30)
*/

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AuthorizesModule;
use App\Models\PlantHoliday;
use App\Services\PlantContextService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class PlantHolidayController extends Controller
{
    use AuthorizesModule;

    protected string $module = 'holiday';

    public function index(PlantContextService $context)
    {
        $this->authorizeModule('menu');
        return Inertia::render('PlantHolidays/Index', [
            'holidays' => PlantHoliday::where('plant_id', $context->requirePlantId())->orderBy('holiday_date')->get(),
        ]);
    }

    public function store(Request $request, PlantContextService $context)
    {
        $this->authorizeModule('create');
        $holiday = new PlantHoliday();
        $holiday->plant_id = $context->requirePlantId();
        return $this->save($request, $holiday);
    }

    public function update(Request $request, PlantHoliday $holiday, PlantContextService $context)
    {
        $this->authorizeModule('edit');
        abort_unless((int) $holiday->plant_id === $context->requirePlantId(), 404);
        return $this->save($request, $holiday);
    }

    private function save(Request $request, PlantHoliday $holiday)
    {
        // TitleCaseInputs formats incoming text before validation.
        if (is_string($category = $request->input('category'))) {
            $request->merge(['category' => strtolower($category)]);
        }
        $unique = Rule::unique('mm_plant_holidays')->where('plant_id', $holiday->plant_id);
        if ($holiday->exists) $unique->ignore($holiday);
        $holiday->fill($request->validate([
            'holiday_date' => ['required', 'date_format:Y-m-d', $unique],
            'name' => ['required', 'string', 'max:150'],
            'category' => ['required', Rule::in(['government', 'other'])],
        ], [
            'category.in' => 'Select Government holiday or Other holiday.',
        ]))->save();
        return back()->with('success', 'Holiday saved.');
    }

    public function destroy(PlantHoliday $holiday, PlantContextService $context)
    {
        $this->authorizeModule('delete');
        abort_unless((int) $holiday->plant_id === $context->requirePlantId(), 404);
        $holiday->delete();
        return back()->with('success', 'Holiday removed.');
    }
}
