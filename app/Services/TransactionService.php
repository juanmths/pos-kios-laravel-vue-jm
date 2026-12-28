<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\StockMovementType;
use App\Enums\TransactionStatus;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Shift;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class TransactionService
{
    public function __construct(private readonly StockService $stockService) {}

    /**
     * Buat transaksi penjualan secara atomik dengan pengurangan stok terkunci (lockForUpdate).
     *
     * @param  array{
     *     shift_id?: int|null,
     *     customer_id?: int|null,
     *     payment_method?: PaymentMethod|string,
     *     discount_amount?: float|int|string,
     *     paid_amount?: float|int|string,
     *     notes?: string|null,
     *     transacted_at?: Carbon|string|null,
     *     items: list<array{
     *         product_id: int,
     *         unit?: \App\Models\ProductUnit|string|int|null,
     *         quantity: float|int|string,
     *         discount_amount?: float|int|string
     *     }>
     * }  $payload
     */
    public function createSale(array $payload, User $cashier): Transaction
    {
        $itemsPayload = $payload['items'] ?? [];

        if (empty($itemsPayload)) {
            throw new InvalidArgumentException('Transaksi harus memiliki minimal satu item.');
        }

        $paymentMethod = $payload['payment_method'] ?? PaymentMethod::Tunai;

        if (! $paymentMethod instanceof PaymentMethod) {
            $paymentMethod = PaymentMethod::from((string) $paymentMethod);
        }

        $customerId = $payload['customer_id'] ?? null;

        if ($paymentMethod === PaymentMethod::Kasbon && ! $customerId) {
            throw new InvalidArgumentException('Transaksi kasbon wajib memilih pelanggan.');
        }

        $orderDiscount = max(0, round((float) ($payload['discount_amount'] ?? 0), 2));
        $clientUuid = isset($payload['client_uuid']) && trim((string) $payload['client_uuid']) !== ''
            ? trim((string) $payload['client_uuid'])
            : null;
        $transactedAt = isset($payload['transacted_at'])
            ? Carbon::parse($payload['transacted_at'])
            : now();

        return DB::transaction(function () use (
            $payload,
            $itemsPayload,
            $paymentMethod,
            $customerId,
            $orderDiscount,
            $clientUuid,
            $transactedAt,
            $cashier,
        ): Transaction {
            if ($clientUuid !== null) {
                $existing = Transaction::query()
                    ->with(['items', 'customer', 'shift', 'user'])
                    ->where('client_uuid', $clientUuid)
                    ->first();

                if ($existing) {
                    return $existing;
                }
            }

            $shiftId = $payload['shift_id'] ?? null;
            $shift = null;

            if ($shiftId !== null) {
                $shift = Shift::query()->whereKey($shiftId)->lockForUpdate()->firstOrFail();

                if (! $shift->isOpen()) {
                    throw new InvalidArgumentException('Shift yang dipilih sudah ditutup.');
                }
            }

            $customer = null;

            if ($customerId !== null) {
                $customer = Customer::query()->whereKey($customerId)->lockForUpdate()->firstOrFail();
            }

            $invoiceNumber = $this->generateInvoiceNumber($transactedAt);

            $transaction = Transaction::create([
                'invoice_number' => $invoiceNumber,
                'client_uuid' => $clientUuid,
                'shift_id' => $shift?->id,
                'user_id' => $cashier->id,
                'customer_id' => $customer?->id,
                'subtotal' => 0,
                'item_discount_total' => 0,
                'discount_amount' => $orderDiscount,
                'total_amount' => 0,
                'paid_amount' => 0,
                'change_amount' => 0,
                'debt_amount' => 0,
                'payment_method' => $paymentMethod,
                'status' => TransactionStatus::Completed,
                'notes' => $payload['notes'] ?? null,
                'transacted_at' => $transactedAt,
            ]);

            $grossSubtotal = 0.0;
            $itemDiscountTotal = 0.0;

            foreach ($itemsPayload as $itemInput) {
                $qty = round((float) ($itemInput['quantity'] ?? 0), 3);

                if ($qty <= 0) {
                    throw new InvalidArgumentException('Jumlah item transaksi harus lebih dari 0.');
                }

                $product = Product::query()
                    ->with('units')
                    ->whereKey($itemInput['product_id'])
                    ->lockForUpdate()
                    ->firstOrFail();

                $pricing = $product->resolvePricing($qty, $itemInput['unit'] ?? null);
                $lineGross = round($qty * $pricing['unit_price'], 2);
                $lineDiscount = max(0, round((float) ($itemInput['discount_amount'] ?? 0), 2));

                if ($lineDiscount > $lineGross) {
                    throw new InvalidArgumentException("Diskon item '{$product->name}' melebihi subtotal item.");
                }

                $lineSubtotal = round($lineGross - $lineDiscount, 2);
                $baseQty = round($qty * $pricing['conversion_factor'], 3);

                $transaction->items()->create([
                    'product_id' => $product->id,
                    'product_unit_id' => $pricing['product_unit_id'],
                    'product_name' => $product->name,
                    'unit_name' => $pricing['unit_name'],
                    'conversion_factor' => $pricing['conversion_factor'],
                    'quantity' => $qty,
                    'base_quantity' => $baseQty,
                    'cost_price' => $pricing['cost_price'],
                    'unit_price' => $pricing['unit_price'],
                    'is_wholesale' => $pricing['is_wholesale'],
                    'discount_amount' => $lineDiscount,
                    'subtotal' => $lineSubtotal,
                ]);

                $this->stockService->deduct(
                    product: $product,
                    quantity: $qty,
                    unit: $pricing['product_unit_id'] ?? $pricing['unit_name'],
                    user: $cashier,
                    reference: $transaction,
                    type: StockMovementType::Sale,
                    notes: "Penjualan {$invoiceNumber}",
                );

                $grossSubtotal = round($grossSubtotal + $lineGross, 2);
                $itemDiscountTotal = round($itemDiscountTotal + $lineDiscount, 2);
            }

            $afterItemDiscount = round($grossSubtotal - $itemDiscountTotal, 2);

            if ($orderDiscount > $afterItemDiscount) {
                throw new InvalidArgumentException('Diskon nota melebihi total belanja.');
            }

            $totalAmount = round($afterItemDiscount - $orderDiscount, 2);
            $paidAmount = isset($payload['paid_amount'])
                ? max(0, round((float) $payload['paid_amount'], 2))
                : ($paymentMethod === PaymentMethod::Kasbon ? 0.0 : $totalAmount);

            $changeAmount = 0.0;
            $debtAmount = 0.0;
            $status = TransactionStatus::Completed;

            if ($paymentMethod === PaymentMethod::Kasbon) {
                if ($paidAmount >= $totalAmount) {
                    $changeAmount = round($paidAmount - $totalAmount, 2);
                    $status = TransactionStatus::Completed;
                } else {
                    $debtAmount = round($totalAmount - $paidAmount, 2);
                    $status = TransactionStatus::Partial;

                    if (! $customer->canAddDebt($debtAmount)) {
                        throw new InvalidArgumentException(
                            "Total kasbon pelanggan '{$customer->name}' melebihi batas kredit."
                        );
                    }

                    $customer->debt_balance = round((float) $customer->debt_balance + $debtAmount, 2);
                    $customer->save();
                }
            } else {
                if ($paidAmount < $totalAmount) {
                    throw new InvalidArgumentException('Nominal pembayaran kurang dari total transaksi.');
                }

                $changeAmount = round($paidAmount - $totalAmount, 2);
            }

            $transaction->update([
                'subtotal' => $grossSubtotal,
                'item_discount_total' => $itemDiscountTotal,
                'discount_amount' => $orderDiscount,
                'total_amount' => $totalAmount,
                'paid_amount' => $paidAmount,
                'change_amount' => $changeAmount,
                'debt_amount' => $debtAmount,
                'status' => $status,
            ]);

            if ($shift !== null) {
                $shift->expected_cash = $shift->calculateExpectedCash();
                $shift->save();
            }

            return $transaction->load(['items', 'customer', 'shift', 'user']);
        });
    }

    private function generateInvoiceNumber(Carbon $date): string
    {
        $prefix = 'INV-'.$date->format('Ymd').'-';

        $lastInvoice = Transaction::query()
            ->where('invoice_number', 'like', $prefix.'%')
            ->orderByDesc('invoice_number')
            ->value('invoice_number');

        $nextNumber = $lastInvoice ? ((int) substr($lastInvoice, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $nextNumber, 4, '0', STR_PAD_LEFT);
    }
}
