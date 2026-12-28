<?php

namespace App\Services;

use App\Enums\CashMovementType;
use App\Enums\ShiftStatus;
use App\Models\CashMovement;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ShiftService
{
    public function openShift(User $user, float $openingCash, ?string $notes = null): Shift
    {
        if ($openingCash < 0) {
            throw new InvalidArgumentException('Modal awal kasir tidak boleh bernilai negatif.');
        }

        return DB::transaction(function () use ($user, $openingCash, $notes): Shift {
            $hasOpenShift = Shift::query()
                ->where('user_id', $user->id)
                ->where('status', ShiftStatus::Open->value)
                ->lockForUpdate()
                ->exists();

            if ($hasOpenShift) {
                throw new InvalidArgumentException("Kasir '{$user->name}' masih memiliki shift yang aktif.");
            }

            $now = now();
            $code = $this->generateShiftCode($now->format('Ymd'));

            return Shift::create([
                'shift_code' => $code,
                'user_id' => $user->id,
                'opened_at' => $now,
                'opening_cash' => round($openingCash, 2),
                'expected_cash' => round($openingCash, 2),
                'status' => ShiftStatus::Open,
                'notes' => $notes,
            ]);
        });
    }

    public function recordCashMovement(
        Shift $shift,
        User $user,
        CashMovementType $type,
        float $amount,
        string $description,
        string $category = 'operasional',
    ): CashMovement {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Nominal kas masuk/keluar harus lebih dari 0.');
        }

        return DB::transaction(function () use ($shift, $user, $type, $amount, $description, $category): CashMovement {
            $lockedShift = Shift::query()
                ->whereKey($shift->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedShift->isOpen()) {
                throw new InvalidArgumentException('Tidak dapat mencatat kas pada shift yang sudah ditutup.');
            }

            $movement = $lockedShift->cashMovements()->create([
                'user_id' => $user->id,
                'type' => $type,
                'category' => $category,
                'amount' => round($amount, 2),
                'description' => $description,
                'recorded_at' => now(),
            ]);

            $lockedShift->expected_cash = $lockedShift->calculateExpectedCash();
            $lockedShift->save();

            return $movement;
        });
    }

    public function closeShift(Shift $shift, User $closedBy, float $actualCash, ?string $notes = null): Shift
    {
        if ($actualCash < 0) {
            throw new InvalidArgumentException('Nominal setoran kas aktual tidak boleh negatif.');
        }

        return DB::transaction(function () use ($shift, $closedBy, $actualCash, $notes): Shift {
            $lockedShift = Shift::query()
                ->whereKey($shift->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedShift->isOpen()) {
                throw new InvalidArgumentException('Shift ini sudah ditutup.');
            }

            $expectedCash = $lockedShift->calculateExpectedCash();
            $actual = round($actualCash, 2);
            $difference = round($actual - $expectedCash, 2);

            $lockedShift->update([
                'closed_by' => $closedBy->id,
                'closed_at' => now(),
                'expected_cash' => $expectedCash,
                'actual_cash' => $actual,
                'cash_difference' => $difference,
                'status' => ShiftStatus::Closed,
                'notes' => $notes ?? $lockedShift->notes,
            ]);

            return $lockedShift->fresh(['user', 'closer', 'cashMovements']);
        });
    }

    private function generateShiftCode(string $dateSegment): string
    {
        $prefix = "SHF-{$dateSegment}-";

        $lastCode = Shift::query()
            ->where('shift_code', 'like', $prefix.'%')
            ->orderByDesc('shift_code')
            ->value('shift_code');

        $nextNumber = $lastCode ? ((int) substr($lastCode, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $nextNumber, 3, '0', STR_PAD_LEFT);
    }
}
