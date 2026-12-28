<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Models\Customer;
use App\Models\DebtPayment;
use App\Models\Shift;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class DebtService
{
    public function recordPayment(
        Customer|int $customer,
        User $user,
        float $amount,
        PaymentMethod $method = PaymentMethod::Tunai,
        ?Shift $shift = null,
        ?Transaction $transaction = null,
        ?string $notes = null,
    ): DebtPayment {
        $paymentAmount = round($amount, 2);

        if ($paymentAmount <= 0) {
            throw new InvalidArgumentException('Nominal pembayaran utang harus lebih dari 0.');
        }

        if ($method === PaymentMethod::Kasbon) {
            throw new InvalidArgumentException('Metode pembayaran utang tidak boleh kasbon.');
        }

        $customerId = $customer instanceof Customer ? $customer->id : $customer;

        return DB::transaction(function () use (
            $customerId,
            $user,
            $paymentAmount,
            $method,
            $shift,
            $transaction,
            $notes,
        ): DebtPayment {
            $lockedCustomer = Customer::query()
                ->whereKey($customerId)
                ->lockForUpdate()
                ->firstOrFail();

            $balanceBefore = (float) $lockedCustomer->debt_balance;

            if ($paymentAmount > $balanceBefore) {
                throw new InvalidArgumentException(
                    "Nominal pembayaran melebihi sisa utang pelanggan '{$lockedCustomer->name}'."
                );
            }

            $balanceAfter = round($balanceBefore - $paymentAmount, 2);
            $lockedCustomer->debt_balance = $balanceAfter;
            $lockedCustomer->save();

            $lockedShift = null;

            if ($shift !== null) {
                $lockedShift = Shift::query()->whereKey($shift->id)->lockForUpdate()->firstOrFail();

                if (! $lockedShift->isOpen()) {
                    throw new InvalidArgumentException('Shift yang dipilih sudah ditutup.');
                }
            }

            $now = now();
            $payment = DebtPayment::create([
                'payment_number' => $this->generatePaymentNumber($now->format('Ymd')),
                'customer_id' => $lockedCustomer->id,
                'transaction_id' => $transaction?->id,
                'shift_id' => $lockedShift?->id,
                'user_id' => $user->id,
                'amount' => $paymentAmount,
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'payment_method' => $method,
                'paid_at' => $now,
                'notes' => $notes,
            ]);

            if ($lockedShift !== null && $method === PaymentMethod::Tunai) {
                $lockedShift->expected_cash = $lockedShift->calculateExpectedCash();
                $lockedShift->save();
            }

            return $payment;
        });
    }

    private function generatePaymentNumber(string $dateSegment): string
    {
        $prefix = "DBT-{$dateSegment}-";

        $lastNumber = DebtPayment::query()
            ->where('payment_number', 'like', $prefix.'%')
            ->orderByDesc('payment_number')
            ->value('payment_number');

        $nextNumber = $lastNumber ? ((int) substr($lastNumber, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $nextNumber, 4, '0', STR_PAD_LEFT);
    }
}
