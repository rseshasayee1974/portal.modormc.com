<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 07:46:36 Asia/Calcutta (UTC+05:30)
*/

namespace App\Models\QC;

use App\Models\ConcreteGrade;
use App\Models\Plant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * IS 456 Table 11 conformity group of consecutive, non-overlapping sample results.
 */
class QcConformityGroup extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'mm_qc_conformity_groups';

    protected $fillable = [
        'plant_id',
        'concrete_grade_id',
        'age_days',
        'group_no',
        'fck_mpa',
        'sd_used_mpa',
        'sd_source',
        'required_mean_mpa',
        'required_min_individual_mpa',
        'actual_mean_mpa',
        'actual_min_individual_mpa',
        'status',
        'criteria_snapshot',
        'evaluated_at',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected $casts = [
        'age_days' => 'integer',
        'group_no' => 'integer',
        'fck_mpa' => 'decimal:2',
        'sd_used_mpa' => 'decimal:3',
        'required_mean_mpa' => 'decimal:2',
        'required_min_individual_mpa' => 'decimal:2',
        'actual_mean_mpa' => 'decimal:2',
        'actual_min_individual_mpa' => 'decimal:2',
        'criteria_snapshot' => 'array',
        'evaluated_at' => 'datetime',
    ];

    public function plant()
    {
        return $this->belongsTo(Plant::class, 'plant_id');
    }

    public function concreteGrade()
    {
        return $this->belongsTo(ConcreteGrade::class, 'concrete_grade_id');
    }

    public function items()
    {
        return $this->hasMany(QcConformityGroupItem::class, 'conformity_group_id')->orderBy('sequence_no');
    }

    public function nonConformances()
    {
        return $this->hasMany(QcNonConformance::class, 'conformity_group_id');
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }
}
