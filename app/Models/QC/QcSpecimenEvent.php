<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 07:46:36 Asia/Calcutta (UTC+05:30)
*/

namespace App\Models\QC;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Append-only custody / lifecycle trail entry for a specimen.
 */
class QcSpecimenEvent extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    public const EVENTS = ['cast', 'demoulded', 'to_curing', 'dispatched', 'received', 'tested', 'damaged', 'discarded'];

    protected $table = 'mm_qc_specimen_events';

    protected $fillable = [
        'specimen_id',
        'event',
        'event_at',
        'location',
        'condition',
        'performed_by',
        'remarks',
    ];

    protected $casts = [
        'event_at' => 'datetime',
    ];

    public function specimen()
    {
        return $this->belongsTo(QcTestSpecimen::class, 'specimen_id');
    }

    public function performer()
    {
        return $this->belongsTo(User::class, 'performed_by');
    }
}
