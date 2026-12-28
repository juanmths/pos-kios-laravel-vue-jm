<?php

namespace App\Models;

use App\Enums\StockMovementType;
use App\Services\StockService;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use InvalidArgumentException;

class Product extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'category_id',
        'supplier_id',
        'sku',
        'barcode',
        'name',
        'base_unit',
        'stock',
        'min_stock',
        'cost_price',
        'retail_price',
        'wholesale_price',
        'wholesale_min_qty',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'stock' => 'decimal:3',
            'min_stock' => 'decimal:3',
            'cost_price' => 'decimal:2',
            'retail_price' => 'decimal:2',
            'wholesale_price' => 'decimal:2',
            'wholesale_min_qty' => 'decimal:3',
            'is_active' => 'boolean',
        ];
    }

    #[Scope]
    protected function active(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    #[Scope]
    protected function lowStock(Builder $query): Builder
    {
        return $query->whereColumn('stock', '<=', 'min_stock');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function units(): HasMany
    {
        return $this->hasMany(ProductUnit::class);
    }

    public function transactionItems(): HasMany
    {
        return $this->hasMany(TransactionItem::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /**
     * Resolve satuan produk berdasarkan instance ProductUnit, ID, nama satuan, atau null (satuan dasar).
     */
    public function resolveUnit(ProductUnit|string|int|null $unit = null): ?ProductUnit
    {
        if ($unit === null) {
            return $this->relationLoaded('units')
                ? $this->units->firstWhere('is_base', true)
                : $this->units()->where('is_base', true)->first();
        }

        if ($unit instanceof ProductUnit) {
            if ($unit->product_id !== $this->id) {
                throw new InvalidArgumentException(
                    "Satuan '{$unit->unit_name}' bukan milik produk '{$this->name}'."
                );
            }

            return $unit;
        }

        if (is_int($unit)) {
            $resolved = $this->relationLoaded('units')
                ? $this->units->firstWhere('id', $unit)
                : $this->units()->whereKey($unit)->first();

            if (! $resolved) {
                throw new InvalidArgumentException(
                    "ID satuan {$unit} tidak ditemukan pada produk '{$this->name}'."
                );
            }

            return $resolved;
        }

        $normalized = Str::lower(trim($unit));

        if ($normalized === '') {
            return $this->resolveUnit(null);
        }

        $units = $this->relationLoaded('units') ? $this->units : $this->units()->get();
        $resolved = $units->first(
            fn (ProductUnit $item): bool => Str::lower(trim($item->unit_name)) === $normalized
        );

        if ($resolved) {
            return $resolved;
        }

        if ($normalized === Str::lower(trim($this->base_unit))) {
            return null;
        }

        throw new InvalidArgumentException(
            "Satuan '{$unit}' tidak terdaftar pada produk '{$this->name}'."
        );
    }

    /**
     * Konversi jumlah pada satuan tertentu ke satuan dasar produk.
     */
    public function convertToBaseQuantity(float|int|string $quantity, ProductUnit|string|int|null $unit = null): float
    {
        $resolvedUnit = $this->resolveUnit($unit);
        $factor = $resolvedUnit ? (float) $resolvedUnit->conversion_factor : 1.0;

        if ($factor <= 0) {
            throw new InvalidArgumentException('Rasio konversi satuan harus lebih dari 0.');
        }

        return round((float) $quantity * $factor, 3);
    }

    /**
     * Konversi jumlah dari satuan dasar produk ke satuan tertentu.
     */
    public function convertFromBaseQuantity(float|int|string $baseQuantity, ProductUnit|string|int|null $unit = null): float
    {
        $resolvedUnit = $this->resolveUnit($unit);
        $factor = $resolvedUnit ? (float) $resolvedUnit->conversion_factor : 1.0;

        if ($factor <= 0) {
            throw new InvalidArgumentException('Rasio konversi satuan harus lebih dari 0.');
        }

        return round((float) $baseQuantity / $factor, 3);
    }

    /**
     * Tentukan satuan, faktor konversi, HPP, dan harga jual (eceran atau grosir) sesuai qty.
     *
     * @return array{
     *     product_unit_id: int|null,
     *     unit_name: string,
     *     conversion_factor: float,
     *     cost_price: float,
     *     unit_price: float,
     *     is_wholesale: bool
     * }
     */
    public function resolvePricing(float|int|string $quantity, ProductUnit|string|int|null $unit = null): array
    {
        $resolvedUnit = $this->resolveUnit($unit);
        $qty = (float) $quantity;

        if ($resolvedUnit) {
            $isWholesale = $resolvedUnit->wholesale_price !== null
                && $resolvedUnit->wholesale_min_qty !== null
                && $qty >= (float) $resolvedUnit->wholesale_min_qty;

            return [
                'product_unit_id' => $resolvedUnit->id,
                'unit_name' => $resolvedUnit->unit_name,
                'conversion_factor' => (float) $resolvedUnit->conversion_factor,
                'cost_price' => (float) $resolvedUnit->cost_price,
                'unit_price' => $isWholesale
                    ? (float) $resolvedUnit->wholesale_price
                    : (float) $resolvedUnit->retail_price,
                'is_wholesale' => $isWholesale,
            ];
        }

        $isWholesale = $this->wholesale_price !== null
            && $this->wholesale_min_qty !== null
            && $qty >= (float) $this->wholesale_min_qty;

        return [
            'product_unit_id' => null,
            'unit_name' => $this->base_unit,
            'conversion_factor' => 1.0,
            'cost_price' => (float) $this->cost_price,
            'unit_price' => $isWholesale
                ? (float) $this->wholesale_price
                : (float) $this->retail_price,
            'is_wholesale' => $isWholesale,
        ];
    }

    /**
     * Potong stok secara aman melalui StockService (DB::transaction + lockForUpdate + konversi satuan).
     */
    public function deductStock(
        float|int|string $quantity,
        ProductUnit|string|int|null $unit = null,
        ?User $user = null,
        ?Model $reference = null,
        StockMovementType $type = StockMovementType::Sale,
        ?string $notes = null,
    ): StockMovement {
        return app(StockService::class)->deduct(
            product: $this,
            quantity: $quantity,
            unit: $unit,
            user: $user,
            reference: $reference,
            type: $type,
            notes: $notes,
        );
    }
}
