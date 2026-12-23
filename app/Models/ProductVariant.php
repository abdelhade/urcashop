<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductVariant extends Model
{
    protected $fillable = [
        'product_id',
        'title',
        'sku',
        'options',
        'price',
        'compare_at_price',
        'stock',
        'low_stock_threshold',
        'is_default',
        'external_source',
        'external_code',
        'external_synced_at',
    ];

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'price' => 'decimal:2',
            'compare_at_price' => 'decimal:2',
            'stock' => 'integer',
            'low_stock_threshold' => 'integer',
            'is_default' => 'boolean',
            'external_synced_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class)->latest();
    }

    public function inStock(bool $trackInventory = true): bool
    {
        if (! $trackInventory) {
            return true;
        }

        return $this->stock > 0;
    }

    public function isLowStock(bool $trackInventory = true): bool
    {
        if (! $trackInventory) {
            return false;
        }

        return $this->stock <= $this->low_stock_threshold;
    }
}
