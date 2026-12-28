<?php

namespace App\Services;

use App\Enums\StockMovementType;
use App\Exceptions\InsufficientStockException;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class StockService
{
    /**
     * Kurangi stok produk dengan DB::transaction(), lockForUpdate(), dan konversi satuan otomatis.
     */
    public function deduct(
        Product|int $product,
        float|int|string $quantity,
        ProductUnit|string|int|null $unit = null,
        ?User $user = null,
        ?Model $reference = null,
        StockMovementType $type = StockMovementType::Sale,
        ?string $notes = null,
    ): StockMovement {
        $qty = round((float) $quantity, 3);

        if ($qty <= 0) {
            throw new InvalidArgumentException('Jumlah pengurangan stok harus lebih dari 0.');
        }

        $productId = $product instanceof Product ? $product->id : $product;

        return DB::transaction(function () use ($productId, $qty, $unit, $user, $reference, $type, $notes): StockMovement {
            $lockedProduct = Product::query()
                ->with('units')
                ->whereKey($productId)
                ->lockForUpdate()
                ->firstOrFail();

            $resolvedUnit = $lockedProduct->resolveUnit($unit);
            $factor = $resolvedUnit ? (float) $resolvedUnit->conversion_factor : 1.0;
            $baseQty = $lockedProduct->convertToBaseQuantity($qty, $resolvedUnit);
            $stockBefore = (float) $lockedProduct->stock;

            if ($stockBefore < $baseQty) {
                throw new InsufficientStockException(
                    "Stok '{$lockedProduct->name}' tidak mencukupi. Tersedia: {$stockBefore} {$lockedProduct->base_unit}, dibutuhkan: {$baseQty} {$lockedProduct->base_unit}."
                );
            }

            $stockAfter = round($stockBefore - $baseQty, 3);
            $lockedProduct->stock = $stockAfter;
            $lockedProduct->save();

            return StockMovement::create([
                'product_id' => $lockedProduct->id,
                'product_unit_id' => $resolvedUnit?->id,
                'user_id' => $user?->id,
                'type' => $type,
                'unit_name' => $resolvedUnit?->unit_name ?? $lockedProduct->base_unit,
                'conversion_factor' => $factor,
                'quantity' => -$qty,
                'base_quantity' => -$baseQty,
                'stock_before' => $stockBefore,
                'stock_after' => $stockAfter,
                'unit_cost' => $resolvedUnit?->cost_price ?? $lockedProduct->cost_price,
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
                'notes' => $notes,
                'moved_at' => now(),
            ]);
        });
    }

    /**
     * Tambah stok produk (kulakan/retur) dengan konversi satuan otomatis.
     */
    public function restock(
        Product|int $product,
        float|int|string $quantity,
        ProductUnit|string|int|null $unit = null,
        ?float $unitCost = null,
        ?User $user = null,
        ?Model $reference = null,
        StockMovementType $type = StockMovementType::Purchase,
        ?string $notes = null,
    ): StockMovement {
        $qty = round((float) $quantity, 3);

        if ($qty <= 0) {
            throw new InvalidArgumentException('Jumlah penambahan stok harus lebih dari 0.');
        }

        $productId = $product instanceof Product ? $product->id : $product;

        return DB::transaction(function () use ($productId, $qty, $unit, $unitCost, $user, $reference, $type, $notes): StockMovement {
            $lockedProduct = Product::query()
                ->with('units')
                ->whereKey($productId)
                ->lockForUpdate()
                ->firstOrFail();

            $resolvedUnit = $lockedProduct->resolveUnit($unit);
            $factor = $resolvedUnit ? (float) $resolvedUnit->conversion_factor : 1.0;
            $baseQty = $lockedProduct->convertToBaseQuantity($qty, $resolvedUnit);
            $stockBefore = (float) $lockedProduct->stock;
            $stockAfter = round($stockBefore + $baseQty, 3);

            $lockedProduct->stock = $stockAfter;
            $lockedProduct->save();

            return StockMovement::create([
                'product_id' => $lockedProduct->id,
                'product_unit_id' => $resolvedUnit?->id,
                'user_id' => $user?->id,
                'type' => $type,
                'unit_name' => $resolvedUnit?->unit_name ?? $lockedProduct->base_unit,
                'conversion_factor' => $factor,
                'quantity' => $qty,
                'base_quantity' => $baseQty,
                'stock_before' => $stockBefore,
                'stock_after' => $stockAfter,
                'unit_cost' => $unitCost ?? ($resolvedUnit?->cost_price ?? $lockedProduct->cost_price),
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
                'notes' => $notes,
                'moved_at' => now(),
            ]);
        });
    }

    /**
     * Penyesuaian stok fisik (stok opname) ke nilai aktual.
     */
    public function adjust(
        Product|int $product,
        float|int|string $actualQuantity,
        ProductUnit|string|int|null $unit = null,
        ?User $user = null,
        ?string $notes = null,
    ): StockMovement {
        $actualQty = round((float) $actualQuantity, 3);

        if ($actualQty < 0) {
            throw new InvalidArgumentException('Stok aktual tidak boleh bernilai negatif.');
        }

        $productId = $product instanceof Product ? $product->id : $product;

        return DB::transaction(function () use ($productId, $actualQty, $unit, $user, $notes): StockMovement {
            $lockedProduct = Product::query()
                ->with('units')
                ->whereKey($productId)
                ->lockForUpdate()
                ->firstOrFail();

            $resolvedUnit = $lockedProduct->resolveUnit($unit);
            $factor = $resolvedUnit ? (float) $resolvedUnit->conversion_factor : 1.0;
            $actualBaseQty = $lockedProduct->convertToBaseQuantity($actualQty, $resolvedUnit);
            $stockBefore = (float) $lockedProduct->stock;
            $baseDiff = round($actualBaseQty - $stockBefore, 3);
            $unitDiff = $factor > 0 ? round($baseDiff / $factor, 3) : $baseDiff;

            $lockedProduct->stock = $actualBaseQty;
            $lockedProduct->save();

            return StockMovement::create([
                'product_id' => $lockedProduct->id,
                'product_unit_id' => $resolvedUnit?->id,
                'user_id' => $user?->id,
                'type' => StockMovementType::Adjustment,
                'unit_name' => $resolvedUnit?->unit_name ?? $lockedProduct->base_unit,
                'conversion_factor' => $factor,
                'quantity' => $unitDiff,
                'base_quantity' => $baseDiff,
                'stock_before' => $stockBefore,
                'stock_after' => $actualBaseQty,
                'unit_cost' => $resolvedUnit?->cost_price ?? $lockedProduct->cost_price,
                'notes' => $notes ?? 'Stok opname',
                'moved_at' => now(),
            ]);
        });
    }
}
