<?php

namespace App\Http\Controllers;

use App\Enums\CashMovementType;
use App\Enums\PaymentMethod;
use App\Exceptions\InsufficientStockException;
use App\Http\Requests\Pos\CashMovementRequest;
use App\Http\Requests\Pos\CheckoutRequest;
use App\Http\Requests\Pos\CloseShiftRequest;
use App\Http\Requests\Pos\OpenShiftRequest;
use App\Http\Requests\Pos\QuickStoreProductRequest;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Services\ProductService;
use App\Services\ShiftService;
use App\Services\TransactionService;
use App\Support\Rupiah;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class PosController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $activeShift = $user->activeShift()
            ->with([
                'cashMovements' => fn ($query) => $query
                    ->orderByDesc('recorded_at')
                    ->orderByDesc('id')
                    ->limit(10),
            ])
            ->first();

        $categories = Category::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'name']);

        $products = Product::query()
            ->active()
            ->with([
                'units:id,product_id,unit_name,conversion_factor,barcode,cost_price,retail_price,wholesale_price,wholesale_min_qty,is_base,is_default',
            ])
            ->select([
                'id',
                'category_id',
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
            ])
            ->orderBy('name')
            ->get()
            ->map(fn (Product $product): array => [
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
            ])
            ->values()
            ->all();

        $customers = Customer::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'phone', 'credit_limit', 'debt_balance'])
            ->map(fn (Customer $customer): array => [
                'id' => $customer->id,
                'code' => $customer->code,
                'name' => $customer->name,
                'phone' => $customer->phone ?? '-',
                'credit_limit' => (float) $customer->credit_limit,
                'debt_balance' => (float) $customer->debt_balance,
            ])
            ->values()
            ->all();

        $shiftPayload = null;

        if ($activeShift) {
            $shiftPayload = [
                'id' => $activeShift->id,
                'shift_code' => $activeShift->shift_code,
                'opened_at' => $activeShift->opened_at?->format('d/m/Y H:i'),
                'opening_cash' => (float) $activeShift->opening_cash,
                'expected_cash' => $activeShift->calculateExpectedCash(),
                'notes' => $activeShift->notes,
                'cash_movements' => $activeShift->cashMovements->map(fn ($movement): array => [
                    'id' => $movement->id,
                    'type' => $movement->type?->value ?? (string) $movement->type,
                    'type_label' => $movement->type?->label() ?? (string) $movement->type,
                    'category' => $movement->category,
                    'amount' => (float) $movement->amount,
                    'description' => $movement->description,
                    'recorded_at' => $movement->recorded_at?->format('H:i'),
                ])->values()->all(),
            ];
        }

        return Inertia::render('Pos/Index', [
            'categories' => $categories,
            'products' => $products,
            'customers' => $customers,
            'activeShift' => $shiftPayload,
            'lastTransaction' => fn () => $request->session()->get('last_transaction'),
            'canAccessDashboard' => $user->isAdminOrOwner(),
            'canAddProduct' => $user->canAddProducts(),
        ]);
    }

    public function storeProduct(QuickStoreProductRequest $request, ProductService $productService): JsonResponse|RedirectResponse
    {
        $product = $productService->createProduct($request->validated(), $request->user());

        if ($request->expectsJson()) {
            return response()->json([
                'message' => "Produk {$product->name} berhasil disimpan.",
                'product' => $productService->formatForPos($product),
            ], 201);
        }

        return back()->with('success', "Produk {$product->name} berhasil disimpan.");
    }

    public function checkout(CheckoutRequest $request, TransactionService $transactionService): RedirectResponse
    {
        $user = $request->user();
        $activeShift = $user->activeShift()->first();

        if (! $activeShift) {
            return back()->withErrors([
                'checkout' => 'Buka shift kasir terlebih dahulu sebelum memproses transaksi.',
            ]);
        }

        $data = $request->validated();

        try {
            $transaction = $transactionService->createSale([
                'shift_id' => $activeShift->id,
                'customer_id' => $data['customer_id'] ?? null,
                'payment_method' => PaymentMethod::from($data['payment_method']),
                'discount_amount' => (float) ($data['discount_amount'] ?? 0),
                'paid_amount' => isset($data['paid_amount']) ? (float) $data['paid_amount'] : null,
                'notes' => $data['notes'] ?? null,
                'items' => $data['items'],
            ], $user);
        } catch (InsufficientStockException|InvalidArgumentException $exception) {
            return back()->withErrors([
                'checkout' => $exception->getMessage(),
            ]);
        }

        $receipt = [
            'invoice_number' => $transaction->invoice_number,
            'transacted_at' => $transaction->transacted_at?->format('d/m/Y H:i'),
            'payment_method' => $transaction->payment_method?->label() ?? (string) $transaction->payment_method,
            'customer_name' => $transaction->customer?->name ?? 'Umum',
            'subtotal' => (float) $transaction->subtotal,
            'item_discount_total' => (float) $transaction->item_discount_total,
            'discount_amount' => (float) $transaction->discount_amount,
            'total_amount' => (float) $transaction->total_amount,
            'paid_amount' => (float) $transaction->paid_amount,
            'change_amount' => (float) $transaction->change_amount,
            'debt_amount' => (float) $transaction->debt_amount,
            'items' => $transaction->items->map(fn ($item): array => [
                'product_name' => $item->product_name,
                'unit_name' => $item->unit_name,
                'quantity' => (float) $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'is_wholesale' => (bool) $item->is_wholesale,
                'subtotal' => (float) $item->subtotal,
            ])->values()->all(),
        ];

        return back()
            ->with('success', "Transaksi {$transaction->invoice_number} berhasil disimpan.")
            ->with('last_transaction', $receipt);
    }

    public function openShift(OpenShiftRequest $request, ShiftService $shiftService): RedirectResponse
    {
        $data = $request->validated();

        try {
            $shift = $shiftService->openShift(
                user: $request->user(),
                openingCash: (float) $data['opening_cash'],
                notes: filled($data['notes'] ?? null) ? trim($data['notes']) : null,
            );
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors([
                'opening_cash' => $exception->getMessage(),
            ]);
        }

        return back()->with('success', "Shift {$shift->shift_code} berhasil dibuka.");
    }

    public function cashMovement(CashMovementRequest $request, ShiftService $shiftService): RedirectResponse
    {
        $activeShift = $request->user()->activeShift()->first();

        if (! $activeShift) {
            return back()->withErrors([
                'amount' => 'Tidak ada shift aktif. Buka shift terlebih dahulu.',
            ]);
        }

        $data = $request->validated();

        try {
            $shiftService->recordCashMovement(
                shift: $activeShift,
                user: $request->user(),
                type: CashMovementType::from($data['type']),
                amount: (float) $data['amount'],
                description: trim($data['description']),
                category: filled($data['category'] ?? null) ? trim($data['category']) : 'operasional',
            );
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors([
                'amount' => $exception->getMessage(),
            ]);
        }

        $label = $data['type'] === 'in' ? 'Kas masuk' : 'Kas keluar';

        return back()->with('success', "{$label} sebesar ".Rupiah::format($data['amount']).' berhasil dicatat.');
    }

    public function closeShift(CloseShiftRequest $request, ShiftService $shiftService): RedirectResponse
    {
        $activeShift = $request->user()->activeShift()->first();

        if (! $activeShift) {
            return back()->withErrors([
                'actual_cash' => 'Tidak ada shift aktif yang dapat ditutup.',
            ]);
        }

        $data = $request->validated();

        try {
            $closedShift = $shiftService->closeShift(
                shift: $activeShift,
                closedBy: $request->user(),
                actualCash: (float) $data['actual_cash'],
                notes: filled($data['notes'] ?? null) ? trim($data['notes']) : null,
            );
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors([
                'actual_cash' => $exception->getMessage(),
            ]);
        }

        $diffText = Rupiah::format((float) $closedShift->cash_difference);

        return back()->with('success', "Shift {$closedShift->shift_code} ditutup. Selisih setoran: {$diffText}.");
    }
}
