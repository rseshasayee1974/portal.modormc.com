<?php

namespace App\Models;

use App\Services\Mobile\QuotationCalculator;
use App\Traits\LogsPushNotifications;
use App\Traits\PlantScoping;
use App\Traits\BatchesAppendedChecks;
use App\Traits\TracksModelChanges;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Quotation extends Model
{
    use HasFactory, LogsPushNotifications, PlantScoping, SoftDeletes, TracksModelChanges, BatchesAppendedChecks;

    protected $table = 'mm_quotations';

    protected $appends = [
        'is_in_use',
        'encrypted_id',
    ];

    protected $fillable = [
        'plant_id',
        'prefix',
        'reference',
        'patron_id',
        'notes',
        'site_id',
        'sales_executive_id',
        'is_tax_inclusive',
        'quote_date',
        'validity_date',
        'tax_id',
        'amount_untaxed',
        'amount_tax',
        'adjustment',
        'amount_total',
        'status',
        'is_customer_po',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected $casts = [
        'mobile_submitted_at' => 'datetime',
        'mobile_reviewed_at' => 'datetime',
        'is_customer_po' => 'integer',
        'sales_executive_id' => 'integer',
        'is_tax_inclusive' => 'boolean',
        'pump_rate' => 'decimal:2',
        'amount_untaxed' => 'decimal:2',
        'amount_tax' => 'decimal:2',
        'adjustment' => 'decimal:2',
        'amount_total' => 'decimal:2',
        'quote_date' => 'date:Y-m-d',
        'validity_date' => 'date:Y-m-d',
    ];

    // Statuses
    const STATUS_DRAFT = 0;

    const STATUS_SENT = 1;

    const STATUS_ACCEPTED = 2;

    const STATUS_REJECTED = 3;

    public static function statusOptions(): array
    {
        return [
            ['label' => 'Draft', 'value' => self::STATUS_DRAFT],
            ['label' => 'Sent', 'value' => self::STATUS_SENT],
            ['label' => 'Accepted', 'value' => self::STATUS_ACCEPTED],
            ['label' => 'Rejected', 'value' => self::STATUS_REJECTED],
        ];
    }

    public function items()
    {
        return $this->hasMany(QuotationItem::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function modifier()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Fat Model: Handles creation of quotation along with its items.
     */
    public static function createWithItems(array $data, $plantId)
    {
        return DB::transaction(function () use ($data, $plantId) {
            $quotationData = collect($data)->except(['items', 'new_site_name'])->toArray();
            $quotationData['plant_id'] = $plantId ?: 1;

            // Handle Dynamic Site Creation
            if (! empty($data['new_site_name'])) {
                $site = Site::create([
                    'name' => $data['new_site_name'],
                    'plant_id' => $quotationData['plant_id'],
                    'type' => 'unloading',
                    'status' => 'Active',
                    'is_active' => true,
                    'created_by' => auth()->id(),
                ]);
                $quotationData['site_id'] = $site->id;
            }

            if (empty($quotationData['reference'])) {
                $quotationData['reference'] = self::generateReference($quotationData['plant_id']);
            }
            $quotationData['quote_date'] = Carbon::parse($quotationData['quote_date'])->toDateString();

            if (isset($quotationData['validity_date'])) {
                $quotationData['validity_date'] = Carbon::parse($quotationData['validity_date'])->toDateString();
            }

            $quotation = self::create($quotationData);

            foreach ($data['items'] as $itemIndex => $itemData) {
                $pumpRates = $itemData['pump_rates'] ?? [];
                $itemPayload = collect($itemData)->except('pump_rates')->toArray();

                $concretePump = $itemData['concrete_pump'] ?? ($pumpRates[0]['concrete_pump'] ?? null);
                $pumpRate = $itemData['pump_rate'] ?? ($pumpRates[0]['pump_rate'] ?? 0);

                $itemPayload['concrete_pump'] = $concretePump;
                $itemPayload['pump_rate'] = $pumpRate;
                if (array_key_exists('discount', $itemPayload)) {
                    $itemPayload = QuotationCalculator::items([$itemIndex => $itemPayload], (bool) ($quotationData['is_tax_inclusive'] ?? false))[0];
                }

                $quotation->items()->create($itemPayload);
            }

            $quotation->updateTotals();

            return $quotation;
        });
    }

    /**
     * Fat Model: Handles update of quotation and its items.
     */
    public function updateWithItems(array $data)
    {
        return DB::transaction(function () use ($data) {
            $quotationData = collect($data)->except('items')->toArray();
            $quotationData['quote_date'] = Carbon::parse($quotationData['quote_date'])->toDateString();

            if (isset($quotationData['validity_date'])) {
                $quotationData['validity_date'] = Carbon::parse($quotationData['validity_date'])->toDateString();
            }

            $this->update($quotationData);

            $itemIds = collect($data['items'])->pluck('id')->filter()->toArray();
            $staleItems = $this->items()->whereNotIn('id', $itemIds)->get();
            foreach ($staleItems as $staleItem) {
                $staleItem->delete();
            }

            foreach ($data['items'] as $itemIndex => $itemData) {
                $pumpRates = $itemData['pump_rates'] ?? [];
                $itemPayload = collect($itemData)->except('pump_rates')->toArray();

                $concretePump = $itemData['concrete_pump'] ?? ($pumpRates[0]['concrete_pump'] ?? null);
                $pumpRate = $itemData['pump_rate'] ?? ($pumpRates[0]['pump_rate'] ?? 0);

                $itemPayload['concrete_pump'] = $concretePump;
                $itemPayload['pump_rate'] = $pumpRate;
                if (array_key_exists('discount', $itemPayload)) {
                    $itemPayload = QuotationCalculator::items([$itemIndex => $itemPayload], (bool) $this->is_tax_inclusive)[0];
                }

                if (isset($itemData['id'])) {
                    $item = $this->items()->find($itemData['id']);
                    if ($item) {
                        $item->update(collect($itemPayload)->except('id')->toArray());
                    }
                } else {
                    $this->items()->create($itemPayload);
                }
            }

            $this->updateTotals();
        });
    }

    public function tax()
    {
        return $this->belongsTo(Tax::class, 'tax_id');
    }

    public function patron()
    {
        return $this->belongsTo(Patron::class);
    }

    public function plant()
    {
        return $this->belongsTo(Plant::class);
    }

    public function site()
    {
        return $this->belongsTo(Site::class);
    }

    public function salesExecutive()
    {
        return $this->belongsTo(Personnel::class, 'sales_executive_id', 'id');
    }

    public function customerPOs()
    {
        return $this->hasMany(CustomerPO::class, 'quotation_id');
    }

    // Business Logic
    public static function generateReference($plantId)
    {
        $now = now();
        $startYear = $now->month >= 4 ? $now->year : $now->year - 1;
        $fyString = substr($startYear, -2) . '-' . substr($startYear + 1, -2);

        $customPrefix = 'QT';
        $settings = CustomSetting::getForModule($plantId, 'batching');
        if (! empty($settings['quote_prefix'])) {
            $customPrefix = $settings['quote_prefix'];
        }

        $basePrefix = rtrim($customPrefix, '/') . '/';
        $compactYear = str_replace('-', '', $fyString);
        $patternPrefix = strtr($basePrefix, ['!' => '!!', '%' => '!%', '_' => '!_']);
        $orders = self::withTrashed()->where('plant_id', $plantId)->select('reference')
            ->where(function ($query) use ($patternPrefix, $fyString, $compactYear) {
                $query->whereRaw("reference LIKE ? ESCAPE '!'", [$patternPrefix . $fyString . '/%'])
                    ->orWhereRaw("reference LIKE ? ESCAPE '!'", [$patternPrefix . $compactYear . '/%'])
                    ->orWhereRaw("reference LIKE ? ESCAPE '!'", [$patternPrefix . '%/' . $fyString]);
            });
        $pattern = '~\A' . preg_quote($basePrefix, '~') . '(?:(?:' . preg_quote($fyString, '~') . '|' . $compactYear
            . ')/([0-9]+)|([0-9]+)/' . preg_quote($fyString, '~') . ')\z~i';
        $highest = 0;
        foreach ($orders->toBase()->cursor() as $order) {
            if (preg_match($pattern, (string) $order->reference, $matches, PREG_UNMATCHED_AS_NULL)) {
                $highest = max($highest, (int) ($matches[1] ?? $matches[2]));
            }
        }
        $sequence = str_pad((string) ($highest + 1), max(0, min(10, (int) ($settings['quote_number_padding'] ?? 0))), '0', STR_PAD_LEFT);
        $format = $settings['quote_number_format'] ?? 'prefix_fy_number';
        $yearAfterNumber = $format === 'prefix_number_fy';
        $prefix = $yearAfterNumber ? $basePrefix : $basePrefix . ($format === 'prefix_compact_fy_number' ? $compactYear : $fyString) . '/';


        return $prefix . $sequence . ($yearAfterNumber ? '/' . $fyString : '');
    }

    public function updateTotals()
    {
        $untaxed = $this->items()->sum('untaxed_amount');
        $taxAmount = $this->items()->sum('tax_amount');

        $this->update([
            'amount_untaxed' => $untaxed,
            'amount_tax' => $taxAmount,
            'amount_total' => $untaxed + $taxAmount + ($this->adjustment ?? 0),
        ]);
    }

    public static function batchedChecks(): array
    {
        return [
            'is_in_use' => ['id', fn (array $ids) => QuotationItem::whereIn('quotation_id', $ids)->distinct()->pluck('quotation_id')->all()],
        ];
    }

    public function getIsInUseAttribute(): bool
    {
        return $this->batchedCheck('is_in_use', fn () => $this->items()->exists());
    }

    public function getEncryptedIdAttribute()
    {
        return encrypt($this->id);
    }

    protected static function booted()
    {
        static::deleting(function ($quotation) {
            if (auth()->check()) {
                $quotation->deleted_by = auth()->id();
                $quotation->saveQuietly();
            }
            foreach ($quotation->items as $item) {
                if (auth()->check()) {
                    $item->deleted_by = auth()->id();
                    $item->saveQuietly();
                }
                $item->delete();
            }
        });
    }
}
