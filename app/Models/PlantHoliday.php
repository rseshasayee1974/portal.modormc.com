<?php

/*
Author: ragul-onemodo
Created: 2026-12-08 17:33:22 Asia/Calcutta (UTC+05:30)
*/

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class PlantHoliday extends Model
{
    protected $table = 'mm_plant_holidays';
    protected $fillable = ['holiday_date', 'name', 'category'];

    public static function dates(int $plantId, string $start, string $end): Collection
    {
        return static::where('plant_id', $plantId)->whereBetween('holiday_date', [$start, $end])
            ->pluck('name', 'holiday_date');
    }
}
