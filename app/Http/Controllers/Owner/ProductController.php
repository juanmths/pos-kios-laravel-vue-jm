<?php

namespace App\Http\Controllers\Owner;

use App\Enums\StockMovementType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Owner\StoreProductRequest;
use App\Http\Requests\Owner\UpdateProductRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $categoryId = $request->query('category_id');
        $stockStatus = (string) $request->query('stock_status', '');

        $productsQuery = Product::query()
            ->with([
                'category:id,name',
                'supplier:id,name',
                'units:id,product_id,unit_name,conversion_factor,barcode,cost_price,retail_price,wholesale_price,wholesale_min_qty,is_base,is_default',
            ])
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.$search.'%';
                $query->where(function ($subQuery) use ($like): void {
                    $subQuery->where('name', 'like', $like)
                        ->orWhere('sku', 'like', $like)
                        ->orWhere('barcode', 'like', $like);
                });
            })
            ->when($categoryId !== null && $categoryId !== '', function ($query) use ($categoryId): void {
                $query->where('category_id', (int) $categoryId);
            })
            ->when($stockStatus === 'out', function ($query): void {
                $query->where('stock', '<=', 0);
            })
            ->when($stockStatus === 'low', function ($query): void {
                $query->where('stock', '>', 0)->whereColumn('stock', '<=', 'min_stock');
            })
            ->when($stockStatus === 'safe', function ($query): void {
                $query->whereColumn('stock', '>', 'min_stock');
            })
            ->orderBy('name');

        $products = $productsQuery
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Product $product): array => [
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
            ]);

        return Inertia::render('Owner/Products/Index', [
            'products' => $products,
            'categories' => Category::query()->active()->orderBy('name')->get(['id', 'name']),
            'suppliers' => Supplier::query()->active()->orderBy('name')->get(['id', 'name']),
            'filters' => [
                'search' => $search,
                'category_id' => $categoryId ? (string) $categoryId : '',
                'stock_status' => $stockStatus,
            ],
        ]);
    }

    public function store(StoreProductRequest $request, StockService $stockService): RedirectResponse
    {
        $data = $request->validated();
        $initialStock = (float) ($data['initial_stock'] ?? 0);

        DB::transaction(function () use ($data, $initialStock, $request, $stockService): void {
            $product = Product::create([
                'category_id' => $data['category_id'] ?? null,
                'supplier_id' => $data['supplier_id'] ?? null,
                'sku' => trim($data['sku']),
                'barcode' => filled($data['barcode'] ?? null) ? trim($data['barcode']) : null,
                'name' => trim($data['name']),
                'base_unit' => trim($data['base_unit']),
                'stock' => 0,
                'min_stock' => $data['min_stock'],
                'cost_price' => $data['cost_price'],
                'retail_price' => $data['retail_price'],
                'wholesale_price' => $data['wholesale_price'] ?? null,
                'wholesale_min_qty' => filled($data['wholesale_price'] ?? null) ? ($data['wholesale_min_qty'] ?? null) : null,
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
                $product->units()->create([
                    'unit_name' => trim($unitData['unit_name']),
                    'conversion_factor' => $unitData['conversion_factor'],
                    'barcode' => filled($unitData['barcode'] ?? null) ? trim($unitData['barcode']) : null,
                    'cost_price' => $unitData['cost_price'],
                    'retail_price' => $unitData['retail_price'],
                    'wholesale_price' => $unitData['wholesale_price'] ?? null,
                    'wholesale_min_qty' => filled($unitData['wholesale_price'] ?? null) ? ($unitData['wholesale_min_qty'] ?? null) : null,
                    'is_base' => false,
                    'is_default' => false,
                ]);
            }

            if ($initialStock > 0) {
                $stockService->restock(
                    product: $product,
                    quantity: $initialStock,
                    unit: $product->base_unit,
                    unitCost: (float) $product->cost_price,
                    user: $request->user(),
                    reference: null,
                    type: StockMovementType::Purchase,
                    notes: 'Stok awal produk baru',
                );
            }
        });

        return back()->with('success', 'Produk berhasil ditambahkan.');
    }

    public function update(UpdateProductRequest $request, Product $product): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($data, $product): void {
            $product->update([
                'category_id' => $data['category_id'] ?? null,
                'supplier_id' => $data['supplier_id'] ?? null,
                'sku' => trim($data['sku']),
                'barcode' => filled($data['barcode'] ?? null) ? trim($data['barcode']) : null,
                'name' => trim($data['name']),
                'base_unit' => trim($data['base_unit']),
                'min_stock' => $data['min_stock'],
                'cost_price' => $data['cost_price'],
                'retail_price' => $data['retail_price'],
                'wholesale_price' => $data['wholesale_price'] ?? null,
                'wholesale_min_qty' => filled($data['wholesale_price'] ?? null) ? ($data['wholesale_min_qty'] ?? null) : null,
                'is_active' => $data['is_active'] ?? true,
            ]);

            $product->units()->updateOrCreate(
                ['is_base' => true],
                [
                    'unit_name' => $product->base_unit,
                    'conversion_factor' => 1,
                    'barcode' => $product->barcode,
                    'cost_price' => $product->cost_price,
                    'retail_price' => $product->retail_price,
                    'wholesale_price' => $product->wholesale_price,
                    'wholesale_min_qty' => $product->wholesale_min_qty,
                    'is_default' => true,
                ]
            );

            $keptUnitIds = [];

            foreach ($data['units'] ?? [] as $unitData) {
                $payload = [
                    'unit_name' => trim($unitData['unit_name']),
                    'conversion_factor' => $unitData['conversion_factor'],
                    'barcode' => filled($unitData['barcode'] ?? null) ? trim($unitData['barcode']) : null,
                    'cost_price' => $unitData['cost_price'],
                    'retail_price' => $unitData['retail_price'],
                    'wholesale_price' => $unitData['wholesale_price'] ?? null,
                    'wholesale_min_qty' => filled($unitData['wholesale_price'] ?? null) ? ($unitData['wholesale_min_qty'] ?? null) : null,
                    'is_base' => false,
                    'is_default' => false,
                ];

                $unitId = isset($unitData['id']) ? (int) $unitData['id'] : null;

                if ($unitId) {
                    $existingUnit = $product->units()->where('is_base', false)->whereKey($unitId)->first();

                    if ($existingUnit) {
                        $existingUnit->update($payload);
                        $keptUnitIds[] = $existingUnit->id;

                        continue;
                    }
                }

                $createdUnit = $product->units()->create($payload);
                $keptUnitIds[] = $createdUnit->id;
            }

            $product->units()
                ->where('is_base', false)
                ->when(count($keptUnitIds) > 0, fn ($query) => $query->whereNotIn('id', $keptUnitIds))
                ->delete();
        });

        return back()->with('success', 'Data produk dan satuan berhasil diperbarui.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        $product->delete();

        return back()->with('success', 'Produk berhasil dihapus.');
    }
}
