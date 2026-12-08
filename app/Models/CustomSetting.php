<?php

namespace App\Models;
use App\Traits\TracksModelChanges;

use Illuminate\Database\Eloquent\SoftDeletes;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CustomSetting extends Model
{
    use SoftDeletes, HasFactory, TracksModelChanges;

    protected $table = 'mm_custom_settings';

    protected $fillable = [
        'plant_id',
        'module_id',
        'module_name',
        'settings',
        'deleted_by',
    ];

    /**
     * Cast settings to array
     */
    protected $casts = [
        'settings' => 'array',
    ];

    /**
     * Backward-compatible attribute aliases for legacy code.
     */
    public function getModuleNameAttribute()
    {
        $value = $this->attributes['module_name'] ?? null;
        return $value === null ? null : strtolower(trim($value));
    }

    public function setModuleNameAttribute($value): void
    {
        $this->attributes['module_name'] = strtolower(trim((string) $value));
    }

    public function getModuleIdAttribute()
    {
        return $this->attributes['module_id'] ?? null;
    }

    public function setModuleIdAttribute($value): void
    {
        $this->attributes['module_id'] = $value;
    }

    public static function batchCreationSource($plantId, ?array $settings = null): string
    {
        $settings ??= self::getForModule($plantId, 'batching');
        $source = $settings['batch_creation_source'] ?? 'sales_order';

        return in_array($source, ['sales_order', 'batch_schedule', 'both'], true) ? $source : 'sales_order';
    }

    public static function dispatchDiscountTaxMode($plantId): string
    {
        return (self::getForModule($plantId, 'batching')['dispatch_discount_tax_mode'] ?? 'after_tax') === 'before_tax'
            ? 'before_tax' : 'after_tax';
    }

    public static function invoiceQuantityBasis($plantId): string
    {
        return (self::getForModule($plantId, 'batching')['invoice_quantity_basis'] ?? 'batch_size') === 'delivered_qty'
            ? 'delivered_qty' : 'batch_size';
    }

    public static function consolidatedAttendanceEnabled($plantId): bool
    {
        return filter_var(self::getForModule($plantId, 'batching')['consolidated_attendance'] ?? true, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Maximum absolute variation allowed for generated actual consumption totals.
     */
    public static function actualConsumptionVariation($plantId): float
    {
        $settings = self::getForModule($plantId, 'batching');
        $value = (float) ($settings['actual_consumption_variation'] ?? $settings['actual_variation_limit'] ?? 5);

        return max(0, $value);
    }

    public static function batchSeriesSettings($plantId, ?array $settings = null): array
    {
        $settings ??= self::getForModule($plantId, 'batching');
        $default = strtoupper((string) ($settings['default_batch_series'] ?? 'NONE'));
        return [
            'selection_enabled' => !array_key_exists('batch_series_enabled', $settings)
                || filter_var($settings['batch_series_enabled'], FILTER_VALIDATE_BOOLEAN),
            'default_series' => in_array($default, ['NONE', 'B', 'P'], true) ? $default : 'NONE',
        ];
    }

    public static function getForModule($plantId, $moduleName)
    {
        return self::where('plant_id', $plantId)
            ->whereRaw('LOWER(TRIM(module_name)) = ?', [strtolower(trim($moduleName))])
            ->first()?->settings ?? [];
    }


    // with stock deduction in batch processing
    // Checked = true = Stock is deducted
    // Unchecked = false = Stock is bypassed

    // Select 'Enable' (1) = Stock is deducted
    // Select 'Disable' (0) = Stock is bypassed
}
