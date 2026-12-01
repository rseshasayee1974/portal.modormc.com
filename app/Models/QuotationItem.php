<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Traits\TracksModelChanges;
use App\Traits\BatchesAppendedChecks;

class QuotationItem extends Model
{
        use HasFactory, SoftDeletes, TracksModelChanges, BatchesAppendedChecks;
    protected $table = 'mm_quotation_items';

    protected $appends = [
        'is_in_use',
    ];
    
    protected $fillable = [
        'quotation_id',
        'mix_design_id',
        'uom_id',
        'quantity',
        'rate',
        'discount_type',
        'discount',
        'discount_amount',
        'tax_id',
        'tax_amount',
        'untaxed_amount',
        'amount_total',
        'concrete_pump',
        'pump_rate',
    ];

    protected $casts = ['discount' => 'decimal:2', 'discount_amount' => 'decimal:2'];

    protected static function booted()
    {
        //
    }

    public function quotation()
    {
        return $this->belongsTo(Quotation::class);
    }

    public function mixDesign()
    {
        return $this->belongsTo(MixDesign::class, 'mix_design_id');
    }
    public function tax()
    {
        return $this->belongsTo(Tax::class, 'tax_id');
    }

    public static function batchedChecks(): array
    {
        return [
            'is_in_use' => ['quotation_id', fn (array $ids) => Quotation::whereIn('id', $ids)->pluck('id')->all()],
        ];
    }

    public function getIsInUseAttribute(): bool
    {
        return $this->batchedCheck('is_in_use', fn () => $this->quotation()->exists());
    }

    public function uom()
    {
        return $this->belongsTo(ProductUnit::class, 'uom_id');
    }
}
