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

class QcCuringLog extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'mm_qc_curing_logs';

    protected $fillable = [
        'plant_id',
        'equipment_id',
        'logged_at',
        'water_temp_c',
        'within_range',
        'logged_by',
        'remarks',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected $casts = [
        'logged_at' => 'datetime',
        'water_temp_c' => 'decimal:2',
        'within_range' => 'boolean',
    ];

    public function plant()
    {
        return $this->belongsTo(Plant::class, 'plant_id');
    }

    public function tank()
    {
        return $this->belongsTo(QcLabEquipment::class, 'equipment_id');
    }

    public function logger()
    {
        return $this->belongsTo(User::class, 'logged_by');
    }
}
