<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 08:06:42 Asia/Calcutta (UTC+05:30)
*/

namespace App\Services\QC;

use App\Models\Dispatch;
use App\Models\QC\QcSample;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * IS 456 cl 15.2.2 sampling frequency: how many samples a pour needs and how many were taken.
 *
 * A "pour" is every completed dispatch of the same plant, customer, unloading site and
 * concrete grade on the same calendar day.
 */
class SamplingFrequencyService
{
    private const EXCLUDED_STATUSES = ['Draft', 'Loading', 'Cancelled'];

    /**
     * Minimum number of samples for a quantity of concrete (m3).
     */
    public function requiredSamples(float $quantityM3): int
    {
        if ($quantityM3 <= 0) {
            return 0;
        }

        $config = config('qc_hardened.sampling_frequency');
        $bands = collect($config)->filter(fn ($band, $key) => is_int($key))->sortBy('max_m3')->values();
        foreach ($bands as $band) {
            if ($quantityM3 <= (float) $band['max_m3'] + 1e-9) {
                return (int) $band['samples'];
            }
        }

        $last = $bands->last();
        $step = max(1.0, (float) ($config['additional_per_m3'] ?? 50));

        return (int) $last['samples'] + (int) ceil(($quantityM3 - (float) $last['max_m3']) / $step - 1e-9);
    }

    /**
     * Sampling requirement for the pour the given dispatch belongs to.
     *
     * @return array{pour_date: string, customer_id: ?int, site_id: ?int, site_name: ?string, concrete_grade_id: ?int,
     *     grade_name: ?string, dispatch_count: int, quantity_m3: float, required: int, taken: int, shortfall: int}
     */
    public function requirementForDispatch(Dispatch $dispatch): array
    {
        $dispatch->loadMissing(['mixDesign.concreteGrade', 'unloadSite']);
        $gradeId = $dispatch->mixDesign?->concrete_grade_id;
        $day = Carbon::parse($dispatch->dispatch_time ?? $dispatch->created_at)->toDateString();

        $pour = DB::table('mm_dispatches as d')
            ->leftJoin('mm_batches as b', 'b.id', '=', 'd.batch_id')
            ->leftJoin('mm_mix_designs as m', 'm.id', '=', 'd.mixdesign_id')
            ->where('d.plant_id', $dispatch->plant_id)
            ->whereNull('d.deleted_at')
            ->whereNotNull('d.dispatch_time')
            ->whereNotIn('d.dispatch_status', self::EXCLUDED_STATUSES)
            ->whereDate('d.dispatch_time', $day)
            ->when($dispatch->customer_id, fn ($q, $id) => $q->where('d.customer_id', $id), fn ($q) => $q->whereNull('d.customer_id'))
            ->when($dispatch->unload_site_id, fn ($q, $id) => $q->where('d.unload_site_id', $id), fn ($q) => $q->whereNull('d.unload_site_id'))
            ->when($gradeId, fn ($q, $id) => $q->where('m.concrete_grade_id', $id), fn ($q) => $q->where('d.mixdesign_id', $dispatch->mixdesign_id))
            ->get(['d.id', DB::raw('COALESCE(d.delivered_qty, b.batch_size, 0) as qty')]);

        $dispatchIds = $pour->pluck('id')->all();
        $quantity = round((float) $pour->sum('qty'), 2);
        $required = $this->requiredSamples($quantity);
        $taken = $dispatchIds
            ? QcSample::where('plant_id', $dispatch->plant_id)->whereIn('dispatch_id', $dispatchIds)->count()
            : 0;

        return [
            'pour_date' => $day,
            'customer_id' => $dispatch->customer_id,
            'site_id' => $dispatch->unload_site_id,
            'site_name' => $dispatch->unloadSite?->name,
            'concrete_grade_id' => $gradeId,
            'grade_name' => $dispatch->mixDesign?->concreteGrade?->name,
            'dispatch_count' => count($dispatchIds),
            'quantity_m3' => $quantity,
            'required' => $required,
            'taken' => $taken,
            'shortfall' => max(0, $required - $taken),
        ];
    }
}
