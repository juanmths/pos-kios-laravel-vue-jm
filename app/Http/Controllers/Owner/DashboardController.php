<?php

namespace App\Http\Controllers\Owner;

use App\Enums\TransactionStatus;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\TransactionItem;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(): Response
    {
        $now = now();
        $todayStart = $now->copy()->startOfDay();
        $todayEnd = $now->copy()->endOfDay();

        $todayTransactionsQuery = Transaction::query()
            ->where('status', '!=', TransactionStatus::Void->value)
            ->whereBetween('transacted_at', [$todayStart, $todayEnd]);

        $todayRevenue = (float) (clone $todayTransactionsQuery)->sum('total_amount');
        $todayCount = (clone $todayTransactionsQuery)->count();

        $todayCost = (float) TransactionItem::query()
            ->whereHas('transaction', function ($query) use ($todayStart, $todayEnd): void {
                $query->where('status', '!=', TransactionStatus::Void->value)
                    ->whereBetween('transacted_at', [$todayStart, $todayEnd]);
            })
            ->selectRaw('COALESCE(SUM(cost_price * quantity), 0) as total_cost')
            ->value('total_cost');

        $todayGrossProfit = round($todayRevenue - $todayCost, 2);

        $totalDebt = (float) Customer::query()->sum('debt_balance');
        $debtorCount = Customer::query()->withDebt()->count();

        // Penjualan 7 hari terakhir (aman untuk SQLite dan MySQL)
        $weekStart = $now->copy()->subDays(6)->startOfDay();
        $weekTransactions = Transaction::query()
            ->where('status', '!=', TransactionStatus::Void->value)
            ->whereBetween('transacted_at', [$weekStart, $todayEnd])
            ->get(['total_amount', 'transacted_at']);

        $groupedByDate = [];

        foreach ($weekTransactions as $transaction) {
            $dateKey = Carbon::parse($transaction->transacted_at)->toDateString();

            if (! isset($groupedByDate[$dateKey])) {
                $groupedByDate[$dateKey] = ['revenue' => 0.0, 'transactions' => 0];
            }

            $groupedByDate[$dateKey]['revenue'] += (float) $transaction->total_amount;
            $groupedByDate[$dateKey]['transactions']++;
        }

        $dailySales = [];

        for ($i = 6; $i >= 0; $i--) {
            $day = $now->copy()->subDays($i);
            $key = $day->toDateString();
            $entry = $groupedByDate[$key] ?? ['revenue' => 0.0, 'transactions' => 0];

            $dailySales[] = [
                'date' => $key,
                'label' => $day->locale('id')->translatedFormat('d M'),
                'day_short' => $day->locale('id')->translatedFormat('D'),
                'revenue' => round($entry['revenue'], 2),
                'transactions' => $entry['transactions'],
            ];
        }

        // Produk terlaris 30 hari terakhir
        $monthStart = $now->copy()->subDays(29)->startOfDay();
        $topProducts = TransactionItem::query()
            ->join('transactions', 'transactions.id', '=', 'transaction_items.transaction_id')
            ->join('products', 'products.id', '=', 'transaction_items.product_id')
            ->where('transactions.status', '!=', TransactionStatus::Void->value)
            ->whereBetween('transactions.transacted_at', [$monthStart, $todayEnd])
            ->groupBy('transaction_items.product_id', 'transaction_items.product_name', 'products.base_unit')
            ->selectRaw('
                transaction_items.product_id,
                transaction_items.product_name,
                products.base_unit,
                COALESCE(SUM(transaction_items.base_quantity), 0) as total_base_qty,
                COALESCE(SUM(transaction_items.subtotal), 0) as total_revenue
            ')
            ->orderByDesc('total_revenue')
            ->limit(5)
            ->get()
            ->map(fn ($row): array => [
                'product_id' => (int) $row->product_id,
                'product_name' => $row->product_name,
                'base_unit' => $row->base_unit,
                'total_base_qty' => (float) $row->total_base_qty,
                'total_revenue' => (float) $row->total_revenue,
            ])
            ->values()
            ->all();

        // Daftar peringatan stok menipis
        $lowStockProducts = Product::query()
            ->active()
            ->lowStock()
            ->with('category:id,name')
            ->select(['id', 'category_id', 'sku', 'name', 'base_unit', 'stock', 'min_stock'])
            ->orderBy('stock')
            ->limit(8)
            ->get()
            ->map(fn (Product $product): array => [
                'id' => $product->id,
                'sku' => $product->sku,
                'name' => $product->name,
                'category' => $product->category?->name ?? '-',
                'base_unit' => $product->base_unit,
                'stock' => (float) $product->stock,
                'min_stock' => (float) $product->min_stock,
            ])
            ->values()
            ->all();

        return Inertia::render('Owner/Dashboard', [
            'metrics' => [
                'today_revenue' => $todayRevenue,
                'today_gross_profit' => $todayGrossProfit,
                'today_transactions' => $todayCount,
                'total_debt' => $totalDebt,
                'debtor_count' => $debtorCount,
            ],
            'dailySales' => $dailySales,
            'topProducts' => $topProducts,
            'lowStockProducts' => $lowStockProducts,
            'categories' => Category::query()->active()->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
