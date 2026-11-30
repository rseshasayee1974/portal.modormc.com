<?php

namespace App\Models\QC;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class QcTestSpecimen extends Model
{
    use HasFactory;

    protected $table = 'mm_qc_test_specimens';

    protected $fillable = [
        'qc_test_set_id',
        'qc_test_id',
        'specimen_index',
        'set_specimen_index',
        'identification_mark',
        'specimen_code',
        'weight_kg',
        'load_kn',
        'cross_sectional_area',
        'measured_length_mm',
        'measured_width_mm',
        'measured_height_mm',
        'density_kg_m3',
        'strength_mpa',
        'failure_type',
        'failure_pattern',
        'photo_path',
        'status',
        'calculation_error',
        'lifecycle_status',
        'demoulded_at',
        'curing_tank_id',
        'received_at',
        'received_condition',
        'tested_by',
        'tested_at',
        'excluded_from_result',
        'exclusion_reason',
    ];

    protected $casts = [
        'specimen_index' => 'integer',
        'set_specimen_index' => 'integer',
        'weight_kg' => 'decimal:3',
        'load_kn' => 'decimal:2',
        'cross_sectional_area' => 'decimal:4',
        'density_kg_m3' => 'decimal:2',
        'strength_mpa' => 'decimal:2',
        'measured_length_mm' => 'decimal:2',
        'measured_width_mm' => 'decimal:2',
        'measured_height_mm' => 'decimal:2',
        'demoulded_at' => 'datetime',
        'received_at' => 'datetime',
        'tested_at' => 'datetime',
        'excluded_from_result' => 'boolean',
    ];

    public function set()
    {
        return $this->belongsTo(QcTestSet::class, 'qc_test_set_id');
    }

    public function test()
    {
        return $this->belongsTo(QcTest::class, 'qc_test_id');
    }

    public function measurements()
    {
        return $this->hasMany(QcTestMeasurement::class, 'qc_test_specimen_id');
    }

    public function curingTank()
    {
        return $this->belongsTo(QcLabEquipment::class, 'curing_tank_id');
    }

    public function events()
    {
        return $this->hasMany(QcSpecimenEvent::class, 'specimen_id')->orderBy('event_at')->orderBy('id');
    }

    public function testedByUser()
    {
        return $this->belongsTo(\App\Models\User::class, 'tested_by');
    }
}
