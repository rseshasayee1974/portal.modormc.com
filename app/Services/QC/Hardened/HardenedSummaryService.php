<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 11:30:47 Asia/Calcutta (UTC+05:30)
*/

namespace App\Services\QC\Hardened;

use App\Models\DashboardAlert;
use App\Models\Plant;
use App\Models\QC\QcGradeStatistic;
use App\Models\QC\QcLabEquipment;
use App\Models\QC\QcNonConformance;
use App\Models\QC\QcTestSet;
use App\Models\QC\QcTestSpecimen;
use App\Services\QC\EquipmentCalibrationGuard;
use Illuminate\Support\Carbon;

/**
 * Today's hardened concrete testing workload and health for one plant: feeds the Quality
 * dashboard tiles and the daily digest alert.
 */
class HardenedSummaryService
{
    public const DIGEST_ALERT = 'qc_hardened_digest';

    public function summary(int $plantId): array
    {
        $today = Carbon::today();
        $pendingSets = QcTestSet::query()->where('status', 'pending')->whereNotNull('scheduled_testing_date')
            ->whereHas('test', fn ($q) => $q->where('plant_id', $plantId)->where('overall_status', 'pending'));

        $recent28 = QcTestSet::query()->whereIn('status', ['pass', 'fail'])
            ->where('testing_date', '>=', $today->copy()->subDays(90))
            ->whereHas('test', fn ($q) => $q->where('plant_id', $plantId)->where('age_days', (int) config('qc_hardened.acceptance_age_days', 28)));
        $tested28 = (clone $recent28)->count();
        $passed28 = (clone $recent28)->where('status', 'pass')->count();

        $alertAfter = (int) config('qc_hardened.demould_window_hours.alert_after', 48);
        $notDemoulded = QcTestSpecimen::query()
            ->where(fn ($q) => $q->where('lifecycle_status', 'cast'))
            ->whereNotNull('specimen_code')
            ->whereHas('set', fn ($q) => $q->where('casting_date', '<=', now()->subHours($alertAfter)))
            ->whereHas('test', fn ($q) => $q->where('plant_id', $plantId))
            ->count();

        $tanks = QcLabEquipment::where('plant_id', $plantId)->ofType(QcLabEquipment::TYPE_CURING_TANK)->active()->get();
        $tanksNoReadingToday = 0;
        $tanksOutOfRange = 0;
        foreach ($tanks as $tank) {
            $last = $tank->curingLogs()->latest('logged_at')->first(['logged_at', 'within_range']);
            if (!$last || $last->logged_at->lt($today)) {
                $tanksNoReadingToday++;
            } elseif (!$last->within_range) {
                $tanksOutOfRange++;
            }
        }

        $guard = app(EquipmentCalibrationGuard::class);
        $calibrationAttention = QcLabEquipment::where('plant_id', $plantId)->active()->get()
            ->filter(fn ($e) => $guard->status($e) !== EquipmentCalibrationGuard::VALID)->count();

        $statistics = QcGradeStatistic::where('plant_id', $plantId)->where('age_days', (int) config('qc_hardened.acceptance_age_days', 28))
            ->with('concreteGrade:id,name')
            ->orderByDesc('computed_at')
            ->get()
            ->unique('concrete_grade_id')
            ->filter(fn ($s) => $s->result_count > 0)
            ->sortBy(fn ($s) => $s->concreteGrade?->name)
            ->map(fn ($s) => [
                'grade' => $s->concreteGrade?->name, 'results' => $s->result_count,
                'mean' => $s->mean_mpa !== null ? (float) $s->mean_mpa : null,
                'sd' => $s->sd_mpa !== null ? (float) $s->sd_mpa : null, 'sd_source' => $s->sd_source,
            ])->values();

        return [
            'due_today' => (clone $pendingSets)->whereDate('scheduled_testing_date', $today->toDateString())->count(),
            'overdue' => (clone $pendingSets)->whereDate('scheduled_testing_date', '<', $today->toDateString())->count(),
            'open_ncrs' => QcNonConformance::where('plant_id', $plantId)->where('status', '!=', 'closed')->count(),
            'pass_rate_28' => $tested28 ? round($passed28 / $tested28 * 100, 1) : null,
            'tested_28' => $tested28,
            'not_demoulded' => $notDemoulded,
            'tanks_no_reading_today' => $tanksNoReadingToday,
            'tanks_out_of_range' => $tanksOutOfRange,
            'calibration_attention' => $calibrationAttention,
            'grade_statistics' => $statistics,
        ];
    }

    /**
     * One dashboard alert per plant per day listing what needs attention (nothing when all is fine).
     */
    public function digest(Plant $plant, bool $dryRun = false): ?string
    {
        $s = $this->summary($plant->id);
        $items = array_filter([
            $s['overdue'] ? "{$s['overdue']} cube set(s) overdue" : null,
            $s['due_today'] ? "{$s['due_today']} set(s) due today" : null,
            $s['not_demoulded'] ? "{$s['not_demoulded']} cube(s) not demoulded after ".config('qc_hardened.demould_window_hours.alert_after', 48).' h' : null,
            $s['tanks_out_of_range'] ? "{$s['tanks_out_of_range']} curing tank(s) out of temperature range" : null,
            $s['tanks_no_reading_today'] ? "{$s['tanks_no_reading_today']} curing tank(s) without a reading today" : null,
            $s['open_ncrs'] ? "{$s['open_ncrs']} open NCR(s)" : null,
        ]);
        if (!$items) {
            return null;
        }
        $message = 'Hardened concrete testing today: '.implode('; ', $items).'.';
        if ($dryRun) {
            return $message;
        }

        $exists = DashboardAlert::where('type', self::DIGEST_ALERT)->where('plant_id', $plant->id)
            ->whereDate('created_at', Carbon::today()->toDateString())->exists();
        if (!$exists) {
            DashboardAlert::create([
                'type' => self::DIGEST_ALERT, 'status' => 'active', 'message' => $message,
                'plant_id' => $plant->id, 'entity_id' => $plant->entity_id, 'date_time_on' => now(),
            ]);
        }

        return $message;
    }
}
