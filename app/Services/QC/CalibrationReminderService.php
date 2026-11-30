<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 07:59:03 Asia/Calcutta (UTC+05:30)
*/

namespace App\Services\QC;

use App\Models\DashboardAlert;
use App\Models\Plant;
use App\Models\QC\QcLabEquipment;
use Illuminate\Support\Carbon;

/**
 * Raises dashboard alerts for active lab equipment whose calibration is expiring,
 * expired or missing. At most one alert per equipment per day.
 */
class CalibrationReminderService
{
    public const ALERT_TYPE = 'qc_calibration_due';

    public function __construct(private EquipmentCalibrationGuard $guard)
    {
    }

    /**
     * @return array{due: int, created: int, items: array<int, array{code: string, name: string, status: string, message: string}>}
     */
    public function scanPlant(Plant $plant, bool $dryRun = false, $today = null): array
    {
        $today = Carbon::parse($today ?? now())->startOfDay();
        $reminderDays = (int) config('qc_hardened.calibration_reminder_days', 15);
        $items = [];
        $created = 0;

        $equipment = QcLabEquipment::where('plant_id', $plant->id)->active()->orderBy('code')->get();
        foreach ($equipment as $item) {
            $status = $this->guard->status($item, $today, $reminderDays);
            if ($status === EquipmentCalibrationGuard::VALID) {
                continue;
            }

            $message = $this->message($item, $status, $today);
            $items[] = ['code' => $item->code, 'name' => $item->name, 'status' => $status, 'message' => $message];

            $alreadyRaised = DashboardAlert::where('type', self::ALERT_TYPE)
                ->where('plant_id', $plant->id)
                ->where('message', $message)
                ->whereDate('created_at', $today->toDateString())
                ->exists();
            if ($dryRun || $alreadyRaised) {
                continue;
            }

            DashboardAlert::create([
                'type' => self::ALERT_TYPE,
                'status' => 'active',
                'message' => $message,
                'plant_id' => $plant->id,
                'entity_id' => $plant->entity_id,
                'date_time_on' => now(),
            ]);
            $created++;
        }

        return ['due' => count($items), 'created' => $created, 'items' => $items];
    }

    private function message(QcLabEquipment $item, string $status, Carbon $today): string
    {
        $label = "{$item->name} ({$item->code})";

        if ($status === EquipmentCalibrationGuard::EXPIRING) {
            $until = $item->validCalibrationOn($today)?->valid_until;
            $days = $until ? (int) $today->diffInDays($until->copy()->startOfDay()) : 0;

            return "Calibration due: {$label} calibration expires on {$until?->toDateString()} ({$days} day(s) left).";
        }

        if ($status === EquipmentCalibrationGuard::EXPIRED) {
            $last = $item->calibrations()->first()?->valid_until?->toDateString();

            return "Calibration expired: {$label} expired on {$last}. Testing with it is blocked until it is recalibrated.";
        }

        return "Calibration missing: {$label} has no calibration on record. Testing with it is blocked.";
    }
}
