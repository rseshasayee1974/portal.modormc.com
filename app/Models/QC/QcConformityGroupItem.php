<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 07:46:36 Asia/Calcutta (UTC+05:30)
*/

namespace App\Models\QC;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class QcConformityGroupItem extends Model
{
    use HasFactory;

    protected $table = 'mm_qc_conformity_group_items';

    protected $fillable = [
        'conformity_group_id',
        'qc_test_set_id',
        'sequence_no',
        'sample_strength_mpa',
        'individual_ok',
    ];

    protected $casts = [
        'sequence_no' => 'integer',
        'sample_strength_mpa' => 'decimal:2',
        'individual_ok' => 'boolean',
    ];

    public function group()
    {
        return $this->belongsTo(QcConformityGroup::class, 'conformity_group_id');
    }

    public function testSet()
    {
        return $this->belongsTo(QcTestSet::class, 'qc_test_set_id');
    }
}
