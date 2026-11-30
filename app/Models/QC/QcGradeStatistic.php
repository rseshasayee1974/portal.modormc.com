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

class QcGradeStatistic extends Model
{
    use HasFactory;

    protected $table = 'mm_qc_grade_statistics';

    protected $fillable = [
        'plant_id',
        'concrete_grade_id',
        'age_days',
        'result_count',
        'mean_mpa',
        'sd_mpa',
        'sd_source',
        'period_from',
        'period_to',
        'computed_at',
    ];

    protected $casts = [
        'age_days' => 'integer',
        'result_count' => 'integer',
        'mean_mpa' => 'decimal:2',
        'sd_mpa' => 'decimal:3',
        'period_from' => 'date',
        'period_to' => 'date',
        'computed_at' => 'datetime',
    ];

    public function plant()
    {
        return $this->belongsTo(Plant::class, 'plant_id');
    }

    public function concreteGrade()
    {
        return $this->belongsTo(ConcreteGrade::class, 'concrete_grade_id');
    }
}
