<?php

namespace App\Models;
use App\Traits\TracksModelChanges;

use Illuminate\Database\Eloquent\Model;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\ProtectsSystemItems;
use App\Traits\PlantScoping;
use App\Traits\BatchesAppendedChecks;
use Illuminate\Support\Arr;

class Patron extends Model
{
        use HasFactory, SoftDeletes, ProtectsSystemItems, PlantScoping, TracksModelChanges, BatchesAppendedChecks;
    
    protected $table = 'mm_patrons';

    protected $hidden = [
        'created_by',
        'updated_by',
        'deleted_by',
        'deleted_at',
    ];
    
    protected static function booted()
    {
// ONLY ACTIVE CUSTOMERS TO BE DISPLAYED GLOBALLY NO OTHER STATUS WILL BE DISPLAYED
        static::addGlobalScope('active_operational_status', function (\Illuminate\Database\Eloquent\Builder $builder) {
            $builder->where('mm_patrons.operational_status', 'active');
        });

        static::creating(function ($patron) {
            if (!$patron->code) {
                $patron->code = self::generateCode($patron->plant_id, $patron->patron_type);
            }
        });

        static::saved(function ($patron) {
            \Illuminate\Support\Facades\Cache::forget("patrons.{$patron->plant_id}");
            \Illuminate\Support\Facades\Cache::forget("patrons.all");
        });

        static::deleted(function ($patron) {
            \Illuminate\Support\Facades\Cache::forget("patrons.{$patron->plant_id}");
            \Illuminate\Support\Facades\Cache::forget("patrons.all");
        });
    }

    // ──────────────────────────────────────────────────────────────
    // Dropdown / Lookup Scopes
    // ──────────────────────────────────────────────────────────────

    /**
     * Scope: active patrons for a given plant (entity_id + plant_id + not deleted).
     * SoftDeletes already excludes deleted_at IS NOT NULL rows automatically.
     *
     * @param  \Illuminate\Database\Eloquent\Builder $query
     * @param  int|array  $plantId
     * @param  int|null   $entityId
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeForPlant($query, $plantId, ?int $entityId = null)
    {
        $query = is_array($plantId)
            ? $query->whereIn('plant_id', $plantId)
            : $query->where('plant_id', $plantId);

        if ($entityId !== null) {
            $query->where('entity_id', $entityId);
        }

        return $query;
    }

    /**
     * Scope: filter by one or more patron types (JSON column).
     *
     * @param  \Illuminate\Database\Eloquent\Builder $query
     * @param  string|array  $types  e.g. 'Vendor', ['Vendor','Transporter']
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeOfType($query, $types)
    {
        $types = Arr::wrap($types);
        return $query->where(function ($q) use ($types) {
            foreach ($types as $type) {
                $q->orWhereJsonContains('patron_type', $type);
            }
        });
    }

    /**
     * Scope: exclude one or more patrons by id (edit/update scenarios).
     *
     * @param  \Illuminate\Database\Eloquent\Builder $query
     * @param  int|array  $id
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeExcludeId($query, $id)
    {
        if (is_array($id)) {
            return $query->whereNotIn('mm_patrons.id', $id);
        }
        
        return $query->where('mm_patrons.id', '!=', $id);
    }

    protected $appends = [
        'name',
                'is_in_use',

    ];

    protected $fillable = [
        'plant_id',
        'code',
        'patron_type',
        'legal_name',
        'sales_executive_id',
        'debit_ledger_id',
        'credit_ledger_id',
        'credit_limit',
        'due_date_days',
        'operational_status',
        'pan_no',
        'gstin',
        'aadhar_number',
        'status',
        'displayed',
        
        'is_system',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected $casts = [
        'credit_limit' => 'decimal:2',
        'due_date_days' => 'integer',
        'status' => 'boolean',
        'displayed' => 'boolean',
        'is_system' => 'boolean',
        'patron_type' => 'array',
    ];

    public function getNameAttribute($value): string
    {
        return $value ?? (string) $this->legal_name;
    }

    public function setNameAttribute(?string $value): void
    {
        $this->attributes['legal_name'] = $value;
    }

    public function salesExecutive()
    {
        return $this->belongsTo(Personnel::class, 'sales_executive_id');
    }

    /**
     * Get the entity associated with the patron.
     */
    public function plant()
    {
        return $this->belongsTo(Plant::class, 'plant_id');
    }

    public function debitLedger()
    {
        return $this->belongsTo(Ledger::class, 'debit_ledger_id');
    }

    public function creditLedger()
    {
        return $this->belongsTo(Ledger::class, 'credit_ledger_id');
    }

    /**
     * Get the user who created the patron.
     */
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function modifier()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    // modifier relation provided by AuditFields trait linked to updated_by


    /**
     * Get the contacts for the patron.
     */
    public function contacts()
    {
        return $this->hasMany(Contact::class);
    }

    /**
     * Get the bank accounts for the patron.
     */
    public function bankAccounts()
    {
        return $this->hasMany(PatronBankAccount::class);
    }

    public function purchaseOrders()
    {
        return $this->hasMany(PurchaseOrder::class);
    }
    public function purchaseOrdersHistory()
    {
        return $this->hasMany(PurchaseOrderHistory::class);
    }
   

    /**
     * Get the personnels for the patron.
     */
    public function personnels()
    {
        return $this->belongsToMany(Personnel::class, 'mm_personnel_patron_rels', 'patron_id', 'employee_id');
    }

    public function addresses()
    {
        return $this->morphToMany(Address::class, 'addressable', 'mm_address_relation');
    }

    public static function generateCode($plantId, $patronTypes)
    {
        $types = (array) $patronTypes;
        $prefix = 'P';
        
        if (in_array('Customer', $types)) $prefix = 'C';
        elseif (in_array('Vendor', $types)) $prefix = 'V';
        elseif (in_array('Transporter', $types)) $prefix = 'T';

        $lastPatron = self::withTrashed()
            ->where('plant_id', $plantId)
            ->where('code', 'like', $prefix . '%')
            ->orderBy('id', 'desc')
            ->first();

        $nextId = 1;
        if ($lastPatron && preg_match('/\d+$/', $lastPatron->code, $matches)) {
            $nextId = intval($matches[0]) + 1;
        }

        return $prefix . str_pad($nextId, 4, '0', STR_PAD_LEFT);
    }

    public static function batchedChecks(): array
    {
        return [
            'is_in_use' => ['id', fn (array $ids) => PurchaseOrder::whereIn('vendor_id', $ids)->distinct()->pluck('vendor_id')->all()],
        ];
    }

     public function getIsInUseAttribute(): bool
    {
        return $this->batchedCheck('is_in_use', fn () => \App\Models\PurchaseOrder::where('vendor_id', $this->id)->exists());
    }
}
