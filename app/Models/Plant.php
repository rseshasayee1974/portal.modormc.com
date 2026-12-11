<?php

namespace App\Models;
use App\Traits\TracksModelChanges;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class Plant extends Model
{
        use HasFactory, SoftDeletes, TracksModelChanges;
    protected $table = 'mm_plants';
    public const CREDENTIAL_FIELDS = ['scheduler_api_token', 'scheduler_client_secret', 'einvoice_secret', 'ewaybill_secret'];
    protected $hidden = [...self::CREDENTIAL_FIELDS, 'bankAccounts'];
    protected $fillable = [
        'entity_id',
        'code',
        'name',
        'mixer_capacity',
        'logo_path',
        'seal_sign_path',
        'upi_qr_path',
        'email_address',
        'mobile_number',
        'plant_type',
        'gstin',
        'ewaybill_client_id',
        'ewaybill_secret',
        'einvoice_client_id',
        'einvoice_secret',
        'latitude',
        'longitude',
        'is_main',
        'is_active',
        'is_initialized',
        'shift_start_time',
        'shift_end_time',
        'scheduler_api_url',
        'scheduler_api_token',
        'scheduler_oauth_url',
        'scheduler_client_id',
        'scheduler_client_secret',
        'plc_ip',
        'last_heartbeat_at',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected $casts = [
        'is_main' => 'boolean',
        'is_active' => 'int',
        'is_initialized' => 'boolean',
        'last_heartbeat_at' => 'datetime',
        'mixer_capacity' => 'float',
    ];

    public function entity()
    {
        return $this->belongsTo(Entity::class, 'entity_id');
    }

    public function bankAccounts()
    {
        return $this->hasMany(PlantBankAccount::class, 'plant_id')->orderByDesc('is_primary')->orderBy('id');
    }

    public function addresses()
    {
        return $this->morphToMany(Address::class, 'addressable', 'mm_address_relation')
            ->orderByDesc('mm_addresses.is_primary')->orderBy('mm_addresses.id');
    }

    public function contacts()
    {
        return $this->morphToMany(Contact::class, 'contactable', 'mm_contact_relation');
    }

    /**
     * Get the shift date and shift name for a given timestamp.
     * Based on shift_start_time (default 12:00:00).
     */
    public function getCurrentShiftInfo($time = null): array
    {
        $time = $time ? \Carbon\Carbon::parse($time) : now();
        $startTime = $this->shift_start_time ?? '12:00:00';

        $shiftStartToday = \Carbon\Carbon::parse($time->format('Y-m-d') . ' ' . $startTime);

        if ($time->lessThan($shiftStartToday)) {
            $shiftDate = $time->copy()->subDay()->format('Y-m-d');
        } else {
            $shiftDate = $time->format('Y-m-d');
        }

        return [
            'shift_date' => $shiftDate,
            'shift' => 'A', // Default shift name
        ];
    }

    public function getEwaybillUsernameAttribute(): ?string
    {
        return $this->attributes['ewaybill_client_id'] ?? null;
    }

    public function getEwaybillPasswordAttribute(): ?string
    {
        return $this->attributes['ewaybill_secret'] ?? null;
    }

    protected static function booted()
    {
        static::saved(function ($plant) {
            \Illuminate\Support\Facades\Cache::forget("plants");
        });

        static::deleted(function ($plant) {
            \Illuminate\Support\Facades\Cache::forget("plants");
        });
    }
    
    public static function plantdetails()
    {
        $plant = Plant::where('is_active', 1)->whereNull('deleted_at')->where('id', session('active_plant_id'))->first();
        return $plant;
    }
}
