<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 07:54:37 Asia/Calcutta (UTC+05:30)
*/

namespace App\Services\QC;

use App\Models\QC\QcEquipmentCalibration;
use App\Models\QC\QcLabEquipment;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Decides whether a piece of lab equipment may be used for testing on a date,
 * and summarises its calibration state for lists and reminders.
 */
class EquipmentCalibrationGuard
{
    public const VALID = 'valid';
    public const EXPIRING = 'expiring';
    public const EXPIRED = 'expired';
    public const NONE = 'none';

    /**
     * Ensure the equipment is active, of the expected type, belongs to the plant and has a
     * passing calibration covering the date. Returns that calibration.
     *
     * @throws ValidationException
     */
    public function assertUsable(
        QcLabEquipment $equipment,
        $date = null,
        ?string $requiredType = null,
        ?int $plantId = null,
        string $field = 'ctm_equipment_id'
    ): QcEquipmentCalibration {
        if ($plantId !== null && (int) $equipment->plant_id !== $plantId) {
            throw ValidationException::withMessages([$field => 'Select equipment belonging to the active plant.']);
        }
        if ($requiredType !== null && $equipment->equipment_type !== $requiredType) {
            throw ValidationException::withMessages([$field => "Select a {$requiredType} for this test."]);
        }
        if (!$equipment->is_active) {
            throw ValidationException::withMessages([$field => "{$equipment->name} is inactive and cannot be used for testing."]);
        }

        $day = Carbon::parse($date ?? now());
        $calibration = $equipment->validCalibrationOn($day);
        if (!$calibration) {
            throw ValidationException::withMessages([
                $field => "{$equipment->name} ({$equipment->code}) has no valid calibration on {$day->toDateString()}. Record a current calibration before testing.",
            ]);
        }

        return $calibration;
    }

    /**
     * Calibration state of the equipment as of the given date.
     */
    public function status(QcLabEquipment $equipment, $date = null, ?int $reminderDays = null): string
    {
        $day = Carbon::parse($date ?? now())->startOfDay();
        $reminderDays ??= (int) config('qc_hardened.calibration_reminder_days', 15);

        $calibration = $equipment->validCalibrationOn($day);
        if (!$calibration) {
            return $equipment->calibrations()->exists() ? self::EXPIRED : self::NONE;
        }

        return $calibration->valid_until->startOfDay()->lte($day->copy()->addDays($reminderDays))
            ? self::EXPIRING
            : self::VALID;
    }
}
