<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 08:14:47 Asia/Calcutta (UTC+05:30)
*/

namespace App\Services\QC;

use App\Models\QC\QcLabEquipment;
use App\Models\QC\QcSpecimenEvent;
use App\Models\QC\QcTestSpecimen;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Moves specimens through their custody lifecycle and records an event for each move.
 *
 * cast -> demoulded -> curing <-> (in_transit -> received) ... -> tested
 * Any specimen not yet tested may be marked damaged or discarded; both exclude it from results.
 */
class SpecimenLifecycleService
{
    /** event => [allowed current statuses, resulting status] */
    public const TRANSITIONS = [
        'demoulded' => [['cast'], 'demoulded'],
        'to_curing' => [['demoulded', 'curing', 'received'], 'curing'],
        'dispatched' => [['cast', 'demoulded', 'curing'], 'in_transit'],
        'received' => [['in_transit'], 'received'],
        'damaged' => [['cast', 'demoulded', 'curing', 'in_transit', 'received'], 'damaged'],
        'discarded' => [['cast', 'demoulded', 'curing', 'in_transit', 'received', 'damaged'], 'discarded'],
    ];

    public const EXCLUDING_EVENTS = ['damaged', 'discarded'];

    public const RECEIVED_CONDITIONS = ['good', 'minor_defect', 'damaged'];

    /**
     * Apply one event to several specimens atomically. Every specimen must belong to the plant
     * and be in a state that allows the event; otherwise nothing is changed.
     *
     * @param  array{event_at?: mixed, curing_tank_id?: ?int, location?: ?string, condition?: ?string, remarks?: ?string}  $meta
     * @return Collection<int, QcTestSpecimen>
     */
    public function transition(array $specimenIds, string $event, int $plantId, array $meta = [], ?int $userId = null): Collection
    {
        if (!isset(self::TRANSITIONS[$event])) {
            throw ValidationException::withMessages(['event' => 'Unknown specimen action.']);
        }
        [$allowedFrom, $resulting] = self::TRANSITIONS[$event];
        $userId ??= auth()->id();
        $eventAt = Carbon::parse($meta['event_at'] ?? now());

        if ($eventAt->isAfter(now()->addMinutes(5))) {
            throw ValidationException::withMessages(['event_at' => 'The time cannot be in the future.']);
        }

        return DB::transaction(function () use ($specimenIds, $event, $plantId, $meta, $userId, $eventAt, $allowedFrom, $resulting) {
            $specimens = QcTestSpecimen::with(['set', 'test:id,plant_id'])
                ->whereIn('id', array_unique(array_map('intval', $specimenIds)))
                ->lockForUpdate()
                ->get();

            if ($specimens->count() !== count(array_unique($specimenIds))
                || $specimens->contains(fn ($s) => (int) $s->test?->plant_id !== $plantId)) {
                throw ValidationException::withMessages(['specimen_ids' => 'Select specimens belonging to the active plant.']);
            }

            $blocked = $specimens->filter(fn ($s) => !in_array($this->statusOf($s), $allowedFrom, true));
            if ($blocked->isNotEmpty()) {
                $list = $blocked->take(5)->map(fn ($s) => ($s->specimen_code ?: '#'.$s->id).' ('.$this->statusOf($s).')')->implode(', ');
                throw ValidationException::withMessages([
                    'specimen_ids' => "Cannot apply \"{$event}\" to: {$list}.",
                ]);
            }

            $tank = $this->resolveTank($event, $meta, $plantId);
            $condition = $this->resolveCondition($event, $meta);
            $remarks = isset($meta['remarks']) ? trim((string) $meta['remarks']) : null;
            if (in_array($event, self::EXCLUDING_EVENTS, true) && !$remarks) {
                throw ValidationException::withMessages(['remarks' => 'Give a reason for marking specimens '.$event.'.']);
            }

            foreach ($specimens as $specimen) {
                $castAt = $specimen->set?->casting_date;
                if ($castAt && $eventAt->lt(Carbon::parse($castAt)->startOfDay())) {
                    throw ValidationException::withMessages(['event_at' => "{$specimen->specimen_code} was cast on {$castAt->toDateString()}; the time cannot be earlier."]);
                }

                $changes = ['lifecycle_status' => $resulting];
                if ($event === 'demoulded') {
                    $changes['demoulded_at'] = $eventAt;
                }
                if ($event === 'to_curing') {
                    $changes['curing_tank_id'] = $tank->id;
                }
                if ($event === 'dispatched') {
                    $changes['curing_tank_id'] = null;
                }
                if ($event === 'received') {
                    $changes['received_at'] = $eventAt;
                    $changes['received_condition'] = $condition;
                }
                if (in_array($event, self::EXCLUDING_EVENTS, true)) {
                    $changes['excluded_from_result'] = true;
                    $changes['exclusion_reason'] = mb_substr($remarks, 0, 255);
                    $changes['curing_tank_id'] = null;
                }
                $specimen->forceFill($changes)->save();

                QcSpecimenEvent::create([
                    'specimen_id' => $specimen->id,
                    'event' => $event,
                    'event_at' => $eventAt,
                    'location' => $tank ? $tank->name.' ('.$tank->code.')' : ($meta['location'] ?? null),
                    'condition' => $condition,
                    'performed_by' => $userId,
                    'remarks' => $remarks ?: null,
                ]);
            }

            return $specimens;
        });
    }

    /**
     * Record that a specimen was crushed. Excluded specimens are never marked tested, and the
     * "tested" event is written once (re-saving results only refreshes tested_at / tested_by).
     */
    public function markTested(QcTestSpecimen $specimen, $testedOn = null, ?string $machine = null, ?int $userId = null): void
    {
        if ($specimen->excluded_from_result) {
            return;
        }
        $userId ??= auth()->id();
        $day = Carbon::parse($testedOn ?? now());
        $testedAt = $day->isToday() ? now() : $day->copy()->setTime(12, 0);
        $firstTime = $specimen->lifecycle_status !== 'tested';

        $specimen->forceFill([
            'lifecycle_status' => 'tested',
            'tested_at' => $testedAt,
            'tested_by' => $userId,
            'curing_tank_id' => null,
        ])->save();

        if ($firstTime && $specimen->specimen_code) {
            QcSpecimenEvent::create([
                'specimen_id' => $specimen->id,
                'event' => 'tested',
                'event_at' => $testedAt,
                'location' => $machine,
                'performed_by' => $userId,
            ]);
        }
    }

    /**
     * Current lifecycle state; coded specimens registered before Phase 3 count as "cast".
     */
    public function statusOf(QcTestSpecimen $specimen): string
    {
        return $specimen->lifecycle_status ?: ($specimen->status === 'completed' ? 'tested' : 'cast');
    }

    private function resolveTank(string $event, array $meta, int $plantId): ?QcLabEquipment
    {
        if ($event !== 'to_curing') {
            return null;
        }
        $tank = !empty($meta['curing_tank_id']) ? QcLabEquipment::find($meta['curing_tank_id']) : null;
        if (!$tank || (int) $tank->plant_id !== $plantId || !$tank->isCuringTank() || !$tank->is_active) {
            throw ValidationException::withMessages(['curing_tank_id' => 'Select an active curing tank of this plant.']);
        }

        return $tank;
    }

    private function resolveCondition(string $event, array $meta): ?string
    {
        if ($event !== 'received') {
            return null;
        }
        $condition = $meta['condition'] ?? null;
        if (!in_array($condition, self::RECEIVED_CONDITIONS, true)) {
            throw ValidationException::withMessages(['condition' => 'Record the condition of the specimens on receipt.']);
        }

        return $condition;
    }
}
