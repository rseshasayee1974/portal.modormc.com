<?php

namespace App\Models;

use App\Traits\TracksModelChanges;
use App\Traits\BatchesAppendedChecks;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class MixDesignItem extends Model
{
    use HasFactory, SoftDeletes, TracksModelChanges, BatchesAppendedChecks;

    protected $table = 'mm_mix_design_items';
    protected $appends = ['used_in_batching'];
    protected $fillable = [
        'plant_id',
        'mix_design_id',
        'product_id',
        'uom_id',
        'rate',
        'actual_quantity',
        'cross_quantity',
        'variation_quantity',
        'display_order',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected $casts = [
        'rate' => 'decimal:4',
        'display_order' => 'integer',
        'actual_quantity' => 'decimal:4',
        'cross_quantity' => 'decimal:4',
        'variation_quantity' => 'decimal:4',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function uom()
    {
        return $this->belongsTo(ProductUnit::class, 'uom_id');
    }

    public function mixDesign()
    {
        return $this->belongsTo(MixDesign::class, 'mix_design_id');
    }
    // The batch relationship is not stored on MixDesignItem; usage is determined via BatchMaterial.

    public function getUsedInBatchingAttribute()
    {
        // An item is considered used in active batching if any BatchMaterial references its product
        // and the associated Batch is not completed.
        return $this->batchedCheck('used_in_batching', fn () => self::batchMaterialsInUse()
            ->where('product_id', $this->product_id)
            ->exists());
    }

    public static function batchedChecks(): array
    {
        return [
            'used_in_batching' => ['product_id', fn (array $ids) => self::batchMaterialsInUse()
                ->whereIn('product_id', $ids)->distinct()->pluck('product_id')->all()],
        ];
    }

    private static function batchMaterialsInUse()
    {
        return \App\Models\BatchMaterial::whereHas('batch', function ($q) {
            $q->whereIn('status', [
                \App\Models\Batch::STATUS_PLANNED,
                \App\Models\Batch::STATUS_LOADING,
                \App\Models\Batch::STATUS_DISPATCHED,
                \App\Models\Batch::STATUS_COMPLETED,
            ]);
        });
    }
}
