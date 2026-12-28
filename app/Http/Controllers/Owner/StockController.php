<?php

namespace App\Http\Controllers\Owner;

use App\Enums\StockMovementType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Owner\RestockRequest;
use App\Http\Requests\Owner\StockOpnameRequest;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StockController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $type = (string) $request->query('type', '');
        $productId = $request->query('product_id');

        $movements = StockMovement::query()
            ->with([
                'product:id,name,sku,base_unit',
                'user:id,name',
            ])
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.$search.'%';
                $query->where(function ($subQuery) use ($like): void {
                    $subQuery->where('notes', 'like', $like)
                        ->orWhereHas('product', function ($productQuery) use ($like): void {
                            $productQuery->where('name', 'like', $like)
                                ->orWhere('sku', 'like', $like);
                        });
                });
            })
            ->when($type !== '', fn ($query) => $query->where('type', $type))
            ->when($productId !== null && $productId !== '' && ! $request->query('open_restock'), function ($query) use ($productId): void {
                $query->where('product_id', (int) $productId);
            })
            ->orderByDesc('moved_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (StockMovement $movement): array => [
                'id' => $movement->id,
                'moved_at' => $movement->moved_at?->format('d/m/Y H:i'),
                'type' => $movement->type?->value ?? (string) $movement->type,
                'type_label' => $movement->type?->label() ?? (string) $movement->type,
                'product_name' => $movement->product?->name ?? '-',
                'product_sku' => $movement->product?->sku ?? '-',
                'base_unit' => $movement->product?->base_unit ?? '',
                'unit_name' => $movement->unit_name,
                'conversion_factor' => (float) $movement->conversion_factor,
                'quantity' => (float) $movement->quantity,
                'base_quantity' => (float) $movement->base_quantity,
                'stock_before' => (float) $movement->stock_before,
                'stock_after' => (float) $movement->stock_after,
                'unit_cost' => $movement->unit_cost !== null ? (float) $movement->unit_cost : null,
                'user_name' => $movement->user?->name ?? 'Sistem',
                'notes' => $movement->notes ?? '-',
            ]);

        $products = Product::query()
            ->active()
            ->with(['units:id,product_id,unit_name,conversion_factor,cost_price,is_base'])
            ->select(['id', 'sku', 'name', 'supplier_id', 'base_unit', 'stock', 'min_stock', 'cost_price'])
            ->orderBy('name')
            ->get()
            ->map(fn (Product $product): array => [
                'id' => $product->id,
                'sku' => $product->sku,
                'name' => $product->name,
                'supplier_id' => $product->supplier_id,
                'base_unit' => $product->base_unit,
                'stock' => (float) $product->stock,
                'min_stock' => (float) $product->min_stock,
                'cost_price' => (float) $product->cost_price,
                'units' => $product->units->map(fn ($unit): array => [
                    'unit_name' => $unit->unit_name,
                    'conversion_factor' => (float) $unit->conversion_factor,
                    'cost_price' => (float) $unit->cost_price,
                    'is_base' => (bool) $unit->is_base,
                ])->values()->all(),
            ])
            ->values()
            ->all();

        return Inertia::render('Owner/Stocks/Index', [
            'movements' => $movements,
            'products' => $products,
            'suppliers' => Supplier::query()->active()->orderBy('name')->get(['id', 'name']),
            'filters' => [
                'search' => $search,
                'type' => $type,
                'product_id' => $productId ? (string) $productId : '',
            ],
            'preselectedProductId' => $productId ? (int) $productId : null,
        ]);
    }

    public function restock(RestockRequest $request, StockService $stockService): RedirectResponse
    {
        $data = $request->validated();
        $product = Product::query()->with('units')->findOrFail($data['product_id']);
        $supplier = filled($data['supplier_id'] ?? null)
            ? Supplier::query()->find($data['supplier_id'])
            : null;

        $noteParts = [];

        if ($supplier) {
            $noteParts[] = "Supplier: {$supplier->name}";
        }

        if (filled($data['notes'] ?? null)) {
            $noteParts[] = trim($data['notes']);
        }

        $notes = count($noteParts) > 0 ? implode(' | ', $noteParts) : 'Barang masuk / kulakan';

        $stockService->restock(
            product: $product,
            quantity: $data['quantity'],
            unit: filled($data['unit'] ?? null) ? $data['unit'] : null,
            unitCost: isset($data['unit_cost']) ? (float) $data['unit_cost'] : null,
            user: $request->user(),
            reference: $supplier,
            type: StockMovementType::Purchase,
            notes: $notes,
        );

        return back()->with('success', "Stok masuk untuk '{$product->name}' berhasil dicatat.");
    }

    public function opname(StockOpnameRequest $request, StockService $stockService): RedirectResponse
    {
        $data = $request->validated();
        $product = Product::query()->with('units')->findOrFail($data['product_id']);

        $stockService->adjust(
            product: $product,
            actualQuantity: $data['actual_quantity'],
            unit: filled($data['unit'] ?? null) ? $data['unit'] : null,
            user: $request->user(),
            notes: trim($data['notes']),
        );

        return back()->with('success', "Penyesuaian stok opname untuk '{$product->name}' berhasil disimpan.");
    }
}
