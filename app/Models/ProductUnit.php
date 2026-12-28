<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductUnit extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_id',
        'unit_name',
        'conversion_factor',
        'barcode',
        'cost_price',
        'retail_price',
        'wholesale_price',
        'wholesale_min_qty',
        'is_base',
        'is_default',
    ];

    protected function casts(): array
    {
        return [
            'conversion_factor' => 'decimal:3',
            'cost_price' => 'decimal:2',
            'retail_price' => 'decimal:2',
            'wholesale_price' => 'decimal:2',
            'wholesale_min_qty' => 'decimal:3',
            'is_base' => 'boolean',
            'is_default' => 'boolean',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function toBaseQuantity(float|int|string $quantity): float
    {
        return round((float) $quantity * (float) $this->conversion_factor, 3);
    }
}
