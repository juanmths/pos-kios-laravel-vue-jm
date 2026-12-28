<?php

namespace App\Services;

use App\Enums\StockMovementType;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProductService
{
    public function __construct(
        private readonly StockService $stockService,
    ) {}

    public function generateSku(?string $barcode = null, ?string $name = null): string
    {
        $cleanBarcode = Str::upper((string) preg_replace('/[^a-zA-Z0-9]/', '', (string) $barcode));

        if ($cleanBarcode !== '') {
            $base = 'PRD-'.substr($cleanBarcode, 0, 16);
        } else {
            $letters = Str::upper((string) preg_replace('/[^a-zA-Z]/', '', (string) $name));
            $prefix = substr($letters, 0, 3);
            if ($prefix === '') {
                $prefix = 'BRG';
            }

            $base = sprintf('%s-%s-%03d', $prefix, now()->format('ymd'), random_int(100, 999));
        }

        $candidate = substr($base, 0, 50);
        $suffix = 2;

        while (Product::withTrashed()->where('sku', $candidate)->exists()) {
            $suffixText = '-'.$suffix;
            $candidate = substr($base, 0, 50 - strlen($suffixText)).$suffixText;
            $suffix++;
        }

        return $candidate;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createProduct(array $data, User $actor): Product
    {
        $initialStock = (float) ($data['initial_stock'] ?? 0);

        return DB::transaction(function () use ($data, $initialStock, $actor): Product {
            $barcode = filled($data['barcode'] ?? null) ? trim((string) $data['barcode']) : null;
            $name = trim((string) $data['name']);
            $sku = filled($data['sku'] ?? null)
                ? trim((string) $data['sku'])
                : $this->generateSku($barcode, $name);

            $wholesalePrice = $data['wholesale_price'] ?? null;
            $wholesaleMinQty = filled($wholesalePrice) ? ($data['wholesale_min_qty'] ?? null) : null;

            $product = Product::create([
                'category_id' => $data['category_id'] ?? null,
                'supplier_id' => $data['supplier_id'] ?? null,
                'sku' => $sku,
                'barcode' => $barcode,
                'name' => $name,
                'base_unit' => trim((string) $data['base_unit']),
                'stock' => 0,
                'min_stock' => $data['min_stock'] ?? 0,
                'cost_price' => $data['cost_price'] ?? 0,
                'retail_price' => $data['retail_price'],
                'wholesale_price' => $wholesalePrice,
                'wholesale_min_qty' => $wholesaleMinQty,
                'is_active' => $data['is_active'] ?? true,
            ]);

            $product->units()->create([
                'unit_name' => $product->base_unit,
                'conversion_factor' => 1,
                'barcode' => $product->barcode,
                'cost_price' => $product->cost_price,
                'retail_price' => $product->retail_price,
                'wholesale_price' => $product->wholesale_price,
                'wholesale_min_qty' => $product->wholesale_min_qty,
                'is_base' => true,
                'is_default' => true,
            ]);

            foreach ($data['units'] ?? [] as $unitData) {
                $unitWholesalePrice = $unitData['wholesale_price'] ?? null;

                $product->units()->create([
                    'unit_name' => trim((string) $unitData['unit_name']),
                    'conversion_factor' => $unitData['conversion_factor'],
                    'barcode' => filled($unitData['barcode'] ?? null) ? trim((string) $unitData['barcode']) : null,
                    'cost_price' => $unitData['cost_price'],
                    'retail_price' => $unitData['retail_price'],
                    'wholesale_price' => $unitWholesalePrice,
                    'wholesale_min_qty' => filled($unitWholesalePrice) ? ($unitData['wholesale_min_qty'] ?? null) : null,
                    'is_base' => false,
                    'is_default' => false,
                ]);
            }

            if ($initialStock > 0) {
                $this->stockService->restock(
                    product: $product,
                    quantity: $initialStock,
                    unit: $product->base_unit,
                    unitCost: (float) $product->cost_price,
                    user: $actor,
                    reference: null,
                    type: StockMovementType::Purchase,
                    notes: 'Stok awal produk baru',
                );
            }

            return $product->fresh(['category:id,name', 'supplier:id,name', 'units']);
        });
    }

    public function findByBarcode(string $code): ?Product
    {
        $trimmed = trim($code);
        if ($trimmed === '') {
            return null;
        }

        $lower = Str::lower($trimmed);

        return Product::query()
            ->with([
                'category:id,name',
                'supplier:id,name',
                'units:id,product_id,unit_name,conversion_factor,barcode,cost_price,retail_price,wholesale_price,wholesale_min_qty,is_base,is_default',
            ])
            ->where(function ($query) use ($lower): void {
                $query->whereRaw('LOWER(barcode) = ?', [$lower])
                    ->orWhereRaw('LOWER(sku) = ?', [$lower])
                    ->orWhereHas('units', function ($unitQuery) use ($lower): void {
                        $unitQuery->whereRaw('LOWER(barcode) = ?', [$lower]);
                    });
            })
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    public function formatForPos(Product $product): array
    {
        return [
            'id' => $product->id,
            'category_id' => $product->category_id,
            'sku' => $product->sku,
            'barcode' => $product->barcode,
            'name' => $product->name,
            'base_unit' => $product->base_unit,
            'stock' => (float) $product->stock,
            'min_stock' => (float) $product->min_stock,
            'cost_price' => (float) $product->cost_price,
            'retail_price' => (float) $product->retail_price,
            'wholesale_price' => $product->wholesale_price !== null ? (float) $product->wholesale_price : null,
            'wholesale_min_qty' => $product->wholesale_min_qty !== null ? (float) $product->wholesale_min_qty : null,
            'units' => $product->units->map(fn ($unit): array => [
                'id' => $unit->id,
                'unit_name' => $unit->unit_name,
                'conversion_factor' => (float) $unit->conversion_factor,
                'barcode' => $unit->barcode,
                'cost_price' => (float) $unit->cost_price,
                'retail_price' => (float) $unit->retail_price,
                'wholesale_price' => $unit->wholesale_price !== null ? (float) $unit->wholesale_price : null,
                'wholesale_min_qty' => $unit->wholesale_min_qty !== null ? (float) $unit->wholesale_min_qty : null,
                'is_base' => (bool) $unit->is_base,
                'is_default' => (bool) $unit->is_default,
            ])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function formatForOwner(Product $product): array
    {
        return [
            'id' => $product->id,
            'category_id' => $product->category_id,
            'supplier_id' => $product->supplier_id,
            'category_name' => $product->category?->name ?? '-',
            'supplier_name' => $product->supplier?->name ?? '-',
            'sku' => $product->sku,
            'barcode' => $product->barcode,
            'name' => $product->name,
            'base_unit' => $product->base_unit,
            'stock' => (float) $product->stock,
            'min_stock' => (float) $product->min_stock,
            'cost_price' => (float) $product->cost_price,
            'retail_price' => (float) $product->retail_price,
            'wholesale_price' => $product->wholesale_price !== null ? (float) $product->wholesale_price : null,
            'wholesale_min_qty' => $product->wholesale_min_qty !== null ? (float) $product->wholesale_min_qty : null,
            'is_active' => (bool) $product->is_active,
            'units' => $product->units->map(fn ($unit): array => [
                'id' => $unit->id,
                'unit_name' => $unit->unit_name,
                'conversion_factor' => (float) $unit->conversion_factor,
                'barcode' => $unit->barcode,
                'cost_price' => (float) $unit->cost_price,
                'retail_price' => (float) $unit->retail_price,
                'wholesale_price' => $unit->wholesale_price !== null ? (float) $unit->wholesale_price : null,
                'wholesale_min_qty' => $unit->wholesale_min_qty !== null ? (float) $unit->wholesale_min_qty : null,
                'is_base' => (bool) $unit->is_base,
            ])->values()->all(),
        ];
    }
}
