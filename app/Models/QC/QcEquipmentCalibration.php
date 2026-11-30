<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 07:46:36 Asia/Calcutta (UTC+05:30)
*/

namespace App\Models\QC;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class QcEquipmentCalibration extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'mm_qc_equipment_calibrations';

    protected $fillable = [
        'equipment_id',
        'calibrated_on',
        'valid_until',
        'agency',
        'certificate_no',
        'certificate_path',
        'result',
        'remarks',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected $casts = [
        'calibrated_on' => 'date',
        'valid_until' => 'date',
    ];

    public function equipment()
    {
        return $this->belongsTo(QcLabEquipment::class, 'equipment_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Short reference stored on test sets, e.g. "CAL/2026/118 (valid to 2027-03-31)".
     */
    public function reference(): string
    {
        return trim(($this->certificate_no ?: 'Calibration #'.$this->id)
            .' (valid to '.$this->valid_until?->toDateString().')');
    }
}
