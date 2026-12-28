<?php

use App\Http\Controllers\Api\PosSyncController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Owner\DashboardController;
use App\Http\Controllers\Owner\DebtController;
use App\Http\Controllers\Owner\ProductController;
use App\Http\Controllers\Owner\ReportController;
use App\Http\Controllers\Owner\StockController;
use App\Http\Controllers\Owner\UserController;
use App\Http\Controllers\PosController;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Shift;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function (Request $request) {
    $products = Product::query()
        ->with([
            'category:id,name',
            'units:id,product_id,unit_name,conversion_factor,cost_price,retail_price,wholesale_price,wholesale_min_qty,is_base',
        ])
        ->select([
            'id',
            'category_id',
            'sku',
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
            'sku' => $product->sku,
            'name' => $product->name,
            'category' => $product->category?->name ?? '-',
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
                'cost_price' => (float) $unit->cost_price,
                'retail_price' => (float) $unit->retail_price,
                'wholesale_price' => $unit->wholesale_price !== null ? (float) $unit->wholesale_price : null,
                'wholesale_min_qty' => $unit->wholesale_min_qty !== null ? (float) $unit->wholesale_min_qty : null,
                'is_base' => (bool) $unit->is_base,
            ])->values()->all(),
        ]);

    return Inertia::render('Welcome', [
        'canAccessDashboard' => (bool) $request->user()?->isAdminOrOwner(),
        'summary' => [
            'categories' => Category::count(),
            'products' => Product::count(),
            'open_shifts' => Shift::open()->count(),
            'total_debt' => (float) Customer::sum('debt_balance'),
        ],
        'products' => $products,
    ]);
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:5,1');
});

Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::get('/manifest.webmanifest', function () {
    $path = public_path('build/manifest.webmanifest');
    abort_unless(is_file($path), 404);

    return response()->file($path, [
        'Content-Type' => 'application/manifest+json; charset=utf-8',
        'Cache-Control' => 'public, max-age=3600',
    ]);
});

Route::get('/sw.js', function () {
    $path = public_path('build/sw.js');
    abort_unless(is_file($path), 404);

    return response()->file($path, [
        'Content-Type' => 'application/javascript; charset=utf-8',
        'Service-Worker-Allowed' => '/',
        'Cache-Control' => 'no-cache, no-store, must-revalidate',
    ]);
});

Route::middleware(['auth', 'role:owner,admin,kasir'])->group(function () {
    Route::get('/pos', [PosController::class, 'index'])->name('pos.index');
    Route::post('/pos/checkout', [PosController::class, 'checkout'])->name('pos.checkout');
    Route::post('/pos/shift/open', [PosController::class, 'openShift'])->name('pos.shift.open');
    Route::post('/pos/shift/cash-movement', [PosController::class, 'cashMovement'])->name('pos.shift.cash');
    Route::post('/pos/shift/close', [PosController::class, 'closeShift'])->name('pos.shift.close');
    Route::get('/products/lookup-barcode', [ProductController::class, 'lookupBarcode'])->name('products.lookup-barcode');
    Route::post('/pos/products', [PosController::class, 'storeProduct'])->name('pos.products.store');
    Route::post('/api/sync-transactions', [PosSyncController::class, 'sync'])->name('api.sync-transactions');
});

Route::middleware(['auth', 'role:owner,admin'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('/products', [ProductController::class, 'index'])->name('products.index');
    Route::post('/products', [ProductController::class, 'store'])->name('products.store');
    Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');
    Route::delete('/products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');

    Route::get('/stocks', [StockController::class, 'index'])->name('stocks.index');
    Route::post('/stocks/restock', [StockController::class, 'restock'])->name('stocks.restock');
    Route::post('/stocks/opname', [StockController::class, 'opname'])->name('stocks.opname');

    Route::get('/debts', [DebtController::class, 'index'])->name('debts.index');
    Route::post('/debts/{customer}/pay', [DebtController::class, 'pay'])->name('debts.pay');

    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');

    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::post('/users', [UserController::class, 'store'])->name('users.store');
    Route::put('/users/settings/kasir-add-product', [UserController::class, 'updateKasirAddProductSetting'])->name('users.settings.kasir-add-product');
    Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
    Route::patch('/users/{user}/toggle-active', [UserController::class, 'toggleActive'])->name('users.toggle-active');
    Route::patch('/users/{user}/toggle-add-product', [UserController::class, 'toggleAddProduct'])->name('users.toggle-add-product');
    Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
});
