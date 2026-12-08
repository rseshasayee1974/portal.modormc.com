<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AuthorizesModule;
use App\Models\ConcreteGrade;
use App\Models\ConcreteGradeItem;
use App\Models\Product;
use App\Models\Entity;
use App\Models\MixDesign;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ConcreteGradeController extends Controller

{
    use AuthorizesModule;

    protected string $module = 'concrete_grades';

  

    public function index()
    {
        $this->authorizeModule('menu');
        $plantId = session('active_plant_id');

        return Inertia::render('ConcreteGrades/Index', [
            'grades' => ConcreteGrade::where('plant_id', $plantId)
                // ->withExists(['mixDesigns as is_in_use'])
                ->with(['items.product'])
                ->latest()
                ->get(),
            'products' => Product::forPlant($plantId)->with(['category', 'unit'])->where('product_type', 'Purchase')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeModule('create');
        $plantId = session('active_plant_id');

        $validated = $request->validate([
            'name' => 'required|string|max:100|unique:mm_concrete_grades,name,NULL,id,plant_id,' . $plantId,
            'concrete_code' => 'nullable|string|max:50|unique:mm_concrete_grades,concrete_code,NULL,id ,plant_id,' . $plantId,
            'hsn_code' => 'nullable|string|max:50',
            'density_mt_per_m3' => 'nullable|decimal:0,3|between:0.001,999.999',
            'concrete_ratio' => 'nullable|string|max:50',
            'cement_ratio' => 'nullable|numeric',
            'sand_ratio' => 'nullable|numeric',
            'aggregate_ratio' => 'nullable|numeric',
            'status' => 'boolean',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|distinct|exists:mm_products,id',
            'items.*.quantity' => 'required|numeric',
        ], [
            'items.*.product_id.distinct' => 'This material is selected more than once. Choose a different material or remove the duplicate row.',
        ]);

        DB::transaction(function () use ($validated, $plantId) {
            $grade = ConcreteGrade::create([
                'plant_id' => $plantId,
                'name' => $validated['name'],
                'concrete_code' => $validated['concrete_code'],
                'hsn_code' => $validated['hsn_code'] ?? null,
                ...\Illuminate\Support\Arr::only($validated, ['density_mt_per_m3']),
                'concrete_ratio' => $validated['concrete_ratio'],
                'cement_ratio' => $validated['cement_ratio'],
                'sand_ratio' => $validated['sand_ratio'],
                'aggregate_ratio' => $validated['aggregate_ratio'],
                'status' => $validated['status'] ?? true,
                'created_by' => Auth::id(),
            ]);

            foreach ($validated['items'] as $index => $item) {
                ConcreteGradeItem::create([
                    'plant_id' => $plantId,
                    'concrete_grade_id' => $grade->id,
                    'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'],
                    'display_order' => $item['display_order'] ?? ($index + 1),
                    'created_by' => Auth::id(),
                ]);
            }
        });

        return redirect()->back()->with('success', 'Concrete Grade master created successfully.');
    }

    public function update(Request $request, ConcreteGrade $concretegrade)
    {
        $this->authorizeModule('edit');
        $plantId = session('active_plant_id');
        abort_unless((int) $concretegrade->plant_id === (int) $plantId, 403);

        $validated = $request->validate([
            'name' => 'required|string|max:100|unique:mm_concrete_grades,name,' . $concretegrade->id . ',id,plant_id,' . $plantId,
            'concrete_code' => 'nullable|string|max:50',
            'hsn_code' => 'nullable|string|max:50',
            'density_mt_per_m3' => 'nullable|decimal:0,3|between:0.001,999.999',
            'concrete_ratio' => 'nullable|string|max:50',
            'cement_ratio' => 'nullable|numeric',
            'sand_ratio' => 'nullable|numeric',
            'aggregate_ratio' => 'nullable|numeric',
            'status' => 'boolean',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|distinct|exists:mm_products,id',
            'items.*.quantity' => 'required|numeric',
        ], [
            'items.*.product_id.distinct' => 'This material is selected more than once. Choose a different material or remove the duplicate row.',
        ]);

        DB::transaction(function () use ($validated, $concretegrade, $plantId) {
            $concretegrade->update([
                'name' => $validated['name'],
                'concrete_code' => $validated['concrete_code'],
                'hsn_code' => $validated['hsn_code'] ?? null,
                ...\Illuminate\Support\Arr::only($validated, ['density_mt_per_m3']),
                'concrete_ratio' => $validated['concrete_ratio'],
                'cement_ratio' => $validated['cement_ratio'],
                'sand_ratio' => $validated['sand_ratio'],
                'aggregate_ratio' => $validated['aggregate_ratio'],
                'status' => $validated['status'] ?? true,
                'updated_by' => Auth::id(),
            ]);

            // The unique grade/product key also covers soft-deleted rows. Replace
            // only this grade's template rows; existing mix designs keep their own items.
            $concretegrade->items()->withTrashed()->forceDelete();

            foreach ($validated['items'] as $index => $item) {
                ConcreteGradeItem::create([
                    'plant_id' => $plantId,
                    'concrete_grade_id' => $concretegrade->id,
                    'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'],
                    'display_order' => $item['display_order'] ?? ($index + 1),
                    'created_by' => Auth::id(),
                    'updated_by' => Auth::id(),
                ]);
            }
        });

        return redirect()->back()->with('success', 'Concrete Grade master updated successfully.');
    }

    public function destroy(ConcreteGrade $concretegrade)
    {

        $this->authorizeModule('delete');

        try {
            $concretegrade->delete();
            return back()->with('success', 'Concrete Grade master deleted successfully.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->with('error', $e->validator->errors()->first());
        }
    }
}
