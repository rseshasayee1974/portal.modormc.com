<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 07:46:36 Asia/Calcutta (UTC+05:30)
*/

namespace App\Models\QC;

use App\Models\ConcreteGrade;
use App\Models\Dispatch;
use App\Models\Patron;
use App\Models\Plant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class QcNonConformance extends Model
{
    use HasFactory, SoftDeletes;

    public const SOURCE_TYPES = ['test_set', 'conformity_group', 'specimen_variation', 'overdue', 'manual'];
    public const SEVERITIES = ['minor', 'major', 'critical'];
    public const STATUSES = ['open', 'investigating', 'closed'];
    public const INVESTIGATION_METHODS = ['none', 'core', 'rebound', 'upv', 'load_test'];
    public const DECISIONS = ['accepted', 'accepted_with_concession', 'rejected', 'remove_and_replace'];

    protected $table = 'mm_qc_non_conformances';

    protected $fillable = [
        'plant_id',
        'ncr_no',
        'source_type',
        'qc_test_id',
        'qc_test_set_id',
        'conformity_group_id',
        'customer_id',
        'dispatch_id',
        'concrete_grade_id',
        'severity',
        'description',
        'root_cause',
        'corrective_action',
        'preventive_action',
        'investigation_method',
        'decision',
        'status',
        'raised_by',
        'closed_by',
        'closed_at',
        'closure_remarks',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected $casts = [
        'closed_at' => 'datetime',
    ];

    public function plant()
    {
        return $this->belongsTo(Plant::class, 'plant_id');
    }

    public function test()
    {
        return $this->belongsTo(QcTest::class, 'qc_test_id');
    }

    public function testSet()
    {
        return $this->belongsTo(QcTestSet::class, 'qc_test_set_id');
    }

    public function conformityGroup()
    {
        return $this->belongsTo(QcConformityGroup::class, 'conformity_group_id');
    }

    public function customer()
    {
        return $this->belongsTo(Patron::class, 'customer_id');
    }

    public function dispatch()
    {
        return $this->belongsTo(Dispatch::class, 'dispatch_id');
    }

    public function concreteGrade()
    {
        return $this->belongsTo(ConcreteGrade::class, 'concrete_grade_id');
    }

    public function raiser()
    {
        return $this->belongsTo(User::class, 'raised_by');
    }

    public function closer()
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /**
     * In-situ samples (core / rebound / UPV) created to investigate this NCR.
     */
    public function investigationSamples()
    {
        return $this->hasMany(QcSample::class, 'non_conformance_id');
    }

    public function isClosed(): bool
    {
        return $this->status === 'closed';
    }
}
