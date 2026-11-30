<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 07:46:36 Asia/Calcutta (UTC+05:30)
*/

namespace App\Models\QC;

use App\Models\Plant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class QcLabEquipment extends Model
{
    use HasFactory, SoftDeletes;

    public const TYPE_CTM = 'CTM';
    public const TYPE_FLEXURE = 'FLEXURE';
    public const TYPE_REBOUND_HAMMER = 'REBOUND_HAMMER';
    public const TYPE_UPV = 'UPV';
    public const TYPE_CURING_TANK = 'CURING_TANK';
    public const TYPE_BALANCE = 'BALANCE';
    public const TYPE_PERMEABILITY = 'PERMEABILITY';
    public const TYPE_RCPT = 'RCPT';

    public const TYPES = [
        self::TYPE_CTM, self::TYPE_FLEXURE, self::TYPE_REBOUND_HAMMER, self::TYPE_UPV,
        self::TYPE_CURING_TANK, self::TYPE_BALANCE, self::TYPE_PERMEABILITY, self::TYPE_RCPT,
    ];

    protected $table = 'mm_qc_lab_equipments';

    protected $fillable = [
        'plant_id',
        'code',
        'name',
        'equipment_type',
        'make_model',
        'serial_no',
        'capacity',
        'capacity_unit',
        'target_temp_min_c',
        'target_temp_max_c',
        'location',
        'is_active',
        'remarks',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected $casts = [
        'capacity' => 'decimal:2',
        'target_temp_min_c' => 'decimal:2',
        'target_temp_max_c' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function plant()
    {
        return $this->belongsTo(Plant::class, 'plant_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function calibrations()
    {
        return $this->hasMany(QcEquipmentCalibration::class, 'equipment_id')->orderByDesc('valid_until');
    }

    public function latestCalibration()
    {
        return $this->hasOne(QcEquipmentCalibration::class, 'equipment_id')->latestOfMany('valid_until');
    }

    public function curingLogs()
    {
        return $this->hasMany(QcCuringLog::class, 'equipment_id');
    }

    public function specimensInTank()
    {
        return $this->hasMany(QcTestSpecimen::class, 'curing_tank_id');
    }

    public function testSets()
    {
        return $this->hasMany(QcTestSet::class, 'ctm_equipment_id');
    }

    /**
     * The passing calibration covering the given date, if any.
     */
    public function validCalibrationOn($date = null): ?QcEquipmentCalibration
    {
        $day = Carbon::parse($date ?? now())->toDateString();

        return $this->calibrations()
            ->where('result', '!=', 'fail')
            ->whereDate('calibrated_on', '<=', $day)
            ->whereDate('valid_until', '>=', $day)
            ->first();
    }

    public function isCuringTank(): bool
    {
        return $this->equipment_type === self::TYPE_CURING_TANK;
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOfType($query, string $type)
    {
        return $query->where('equipment_type', $type);
    }
}
