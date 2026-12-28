<?php

namespace App\Http\Controllers\Owner;

use App\Enums\PaymentMethod;
use App\Enums\TransactionStatus;
use App\Http\Controllers\Controller;
use App\Models\Shift;
use App\Models\Transaction;
use App\Models\TransactionItem;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    public function index(Request $request): Response
    {
        $startDate = (string) $request->query('start_date', now()->startOfMonth()->toDateString());
        $endDate = (string) $request->query('end_date', now()->toDateString());
        $paymentMethod = (string) $request->query('payment_method', '');

        $startAt = Carbon::parse($startDate)->startOfDay();
        $endAt = Carbon::parse($endDate)->endOfDay();

        if ($startAt->gt($endAt)) {
            [$startAt, $endAt] = [$endAt->copy()->startOfDay(), $startAt->copy()->endOfDay()];
            $startDate = $startAt->toDateString();
            $endDate = $endAt->toDateString();
        }

        $baseQuery = Transaction::query()
            ->where('status', '!=', TransactionStatus::Void->value)
            ->whereBetween('transacted_at', [$startAt, $endAt]);

        $filteredQuery = (clone $baseQuery)
            ->when($paymentMethod !== '', fn ($query) => $query->where('payment_method', $paymentMethod));

        $revenue = (float) (clone $filteredQuery)->sum('total_amount');
        $transactionCount = (clone $filteredQuery)->count();
        $totalDiscount = (float) (clone $filteredQuery)
            ->selectRaw('COALESCE(SUM(item_discount_total + discount_amount), 0) as total_disc')
            ->value('total_disc');

        $totalCost = (float) TransactionItem::query()
            ->whereHas('transaction', function ($query) use ($startAt, $endAt, $paymentMethod): void {
                $query->where('status', '!=', TransactionStatus::Void->value)
                    ->whereBetween('transacted_at', [$startAt, $endAt])
                    ->when($paymentMethod !== '', fn ($sub) => $sub->where('payment_method', $paymentMethod));
            })
            ->selectRaw('COALESCE(SUM(cost_price * quantity), 0) as total_cost')
            ->value('total_cost');

        $grossProfit = round($revenue - $totalCost, 2);
        $grossMargin = $revenue > 0 ? round(($grossProfit / $revenue) * 100, 1) : 0.0;

        // Rekap per metode pembayaran (seluruh metode dalam periode)
        $allPeriodTotal = (float) (clone $baseQuery)->sum('total_amount');
        $methodTotals = (clone $baseQuery)
            ->selectRaw('payment_method, COUNT(*) as tx_count, COALESCE(SUM(total_amount), 0) as tx_total')
            ->groupBy('payment_method')
            ->get()
            ->keyBy(fn ($row): string => $row->payment_method instanceof PaymentMethod
                ? $row->payment_method->value
                : (string) $row->payment_method);

        $paymentBreakdown = collect(PaymentMethod::cases())->map(function (PaymentMethod $method) use ($methodTotals, $allPeriodTotal): array {
            $row = $methodTotals->get($method->value);
            $total = $row ? (float) $row->tx_total : 0.0;
            $count = $row ? (int) $row->tx_count : 0;

            return [
                'method' => $method->value,
                'label' => $method->label(),
                'transactions' => $count,
                'total' => $total,
                'percentage' => $allPeriodTotal > 0 ? round(($total / $allPeriodTotal) * 100, 1) : 0.0,
            ];
        })->values()->all();

        $transactions = (clone $filteredQuery)
            ->with(['user:id,name', 'customer:id,name'])
            ->orderByDesc('transacted_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Transaction $tx): array => [
                'id' => $tx->id,
                'invoice_number' => $tx->invoice_number,
                'transacted_at' => $tx->transacted_at?->format('d/m/Y H:i'),
                'cashier_name' => $tx->user?->name ?? '-',
                'customer_name' => $tx->customer?->name ?? 'Umum',
                'payment_method' => $tx->payment_method?->value ?? (string) $tx->payment_method,
                'payment_label' => $tx->payment_method?->label() ?? (string) $tx->payment_method,
                'status' => $tx->status?->value ?? (string) $tx->status,
                'status_label' => $tx->status?->label() ?? (string) $tx->status,
                'total_discount' => (float) $tx->item_discount_total + (float) $tx->discount_amount,
                'total_amount' => (float) $tx->total_amount,
                'debt_amount' => (float) $tx->debt_amount,
            ]);

        $shifts = Shift::query()
            ->with(['user:id,name', 'closer:id,name'])
            ->whereBetween('opened_at', [$startAt, $endAt])
            ->orderByDesc('opened_at')
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->map(fn (Shift $shift): array => [
                'id' => $shift->id,
                'shift_code' => $shift->shift_code,
                'cashier_name' => $shift->user?->name ?? '-',
                'closer_name' => $shift->closer?->name ?? '-',
                'opened_at' => $shift->opened_at?->format('d/m/Y H:i'),
                'closed_at' => $shift->closed_at?->format('d/m/Y H:i') ?? '-',
                'opening_cash' => (float) $shift->opening_cash,
                'expected_cash' => (float) $shift->expected_cash,
                'actual_cash' => $shift->actual_cash !== null ? (float) $shift->actual_cash : null,
                'cash_difference' => $shift->cash_difference !== null ? (float) $shift->cash_difference : null,
                'status' => $shift->status?->value ?? (string) $shift->status,
                'status_label' => $shift->status?->label() ?? (string) $shift->status,
            ])
            ->values()
            ->all();

        return Inertia::render('Owner/Reports/Index', [
            'summary' => [
                'revenue' => $revenue,
                'gross_profit' => $grossProfit,
                'gross_margin_percent' => $grossMargin,
                'total_discount' => $totalDiscount,
                'transaction_count' => $transactionCount,
            ],
            'paymentBreakdown' => $paymentBreakdown,
            'transactions' => $transactions,
            'shifts' => $shifts,
            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'payment_method' => $paymentMethod,
            ],
        ]);
    }
}
