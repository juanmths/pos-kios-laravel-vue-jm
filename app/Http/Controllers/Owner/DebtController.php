<?php

namespace App\Http\Controllers\Owner;

use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Http\Requests\Owner\RecordDebtPaymentRequest;
use App\Models\Customer;
use App\Models\DebtPayment;
use App\Models\Transaction;
use App\Services\DebtService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class DebtController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $onlyDebtors = $request->query('only_debtors', '1') !== '0';

        $customers = Customer::query()
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.$search.'%';
                $query->where(function ($subQuery) use ($like): void {
                    $subQuery->where('name', 'like', $like)
                        ->orWhere('code', 'like', $like)
                        ->orWhere('phone', 'like', $like);
                });
            })
            ->when($onlyDebtors, fn ($query) => $query->where('debt_balance', '>', 0))
            ->with([
                'transactions' => fn ($query) => $query
                    ->where('debt_amount', '>', 0)
                    ->orderByDesc('transacted_at')
                    ->select(['id', 'customer_id', 'invoice_number', 'total_amount', 'debt_amount', 'transacted_at']),
            ])
            ->withCount([
                'transactions as kasbon_count' => fn ($query) => $query->where('debt_amount', '>', 0),
            ])
            ->orderByDesc('debt_balance')
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Customer $customer): array => [
                'id' => $customer->id,
                'code' => $customer->code,
                'name' => $customer->name,
                'phone' => $customer->phone ?? '-',
                'address' => $customer->address ?? '-',
                'credit_limit' => (float) $customer->credit_limit,
                'debt_balance' => (float) $customer->debt_balance,
                'kasbon_count' => (int) $customer->kasbon_count,
                'recent_invoices' => $customer->transactions->take(5)->map(fn (Transaction $tx): array => [
                    'id' => $tx->id,
                    'invoice_number' => $tx->invoice_number,
                    'debt_amount' => (float) $tx->debt_amount,
                    'transacted_at' => $tx->transacted_at?->format('d/m/Y'),
                ])->values()->all(),
            ]);

        $todayStart = now()->startOfDay();
        $todayEnd = now()->endOfDay();

        $recentPayments = DebtPayment::query()
            ->with([
                'customer:id,name',
                'user:id,name',
                'transaction:id,invoice_number',
            ])
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->map(fn (DebtPayment $payment): array => [
                'id' => $payment->id,
                'payment_number' => $payment->payment_number,
                'paid_at' => $payment->paid_at?->format('d/m/Y H:i'),
                'customer_name' => $payment->customer?->name ?? '-',
                'invoice_number' => $payment->transaction?->invoice_number ?? '-',
                'payment_method' => $payment->payment_method?->label() ?? (string) $payment->payment_method,
                'amount' => (float) $payment->amount,
                'balance_after' => (float) $payment->balance_after,
                'user_name' => $payment->user?->name ?? '-',
                'notes' => $payment->notes ?? '-',
            ])
            ->values()
            ->all();

        return Inertia::render('Owner/Debts/Index', [
            'customers' => $customers,
            'summary' => [
                'total_debt' => (float) Customer::query()->sum('debt_balance'),
                'debtor_count' => Customer::query()->withDebt()->count(),
                'today_payments_total' => (float) DebtPayment::query()
                    ->whereBetween('paid_at', [$todayStart, $todayEnd])
                    ->sum('amount'),
            ],
            'recentPayments' => $recentPayments,
            'filters' => [
                'search' => $search,
                'only_debtors' => $onlyDebtors,
            ],
        ]);
    }

    public function pay(RecordDebtPaymentRequest $request, Customer $customer, DebtService $debtService): RedirectResponse
    {
        $data = $request->validated();
        $activeShift = $request->user()->activeShift()->first();
        $transaction = filled($data['transaction_id'] ?? null)
            ? Transaction::query()->where('customer_id', $customer->id)->find($data['transaction_id'])
            : null;

        try {
            $debtService->recordPayment(
                customer: $customer,
                user: $request->user(),
                amount: (float) $data['amount'],
                method: PaymentMethod::from($data['payment_method']),
                shift: $activeShift,
                transaction: $transaction,
                notes: filled($data['notes'] ?? null) ? trim($data['notes']) : null,
            );
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['amount' => $exception->getMessage()]);
        }

        return back()->with('success', "Pembayaran kasbon '{$customer->name}' berhasil dicatat.");
    }
}
