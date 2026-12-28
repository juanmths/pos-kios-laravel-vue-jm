<?php

namespace App\Models;

use App\Enums\CashMovementType;
use App\Enums\PaymentMethod;
use App\Enums\ShiftStatus;
use App\Enums\TransactionStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Shift extends Model
{
    use HasFactory;

    protected $fillable = [
        'shift_code',
        'user_id',
        'closed_by',
        'opened_at',
        'closed_at',
        'opening_cash',
        'expected_cash',
        'actual_cash',
        'cash_difference',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'opening_cash' => 'decimal:2',
            'expected_cash' => 'decimal:2',
            'actual_cash' => 'decimal:2',
            'cash_difference' => 'decimal:2',
            'status' => ShiftStatus::class,
        ];
    }

    #[Scope]
    protected function open(Builder $query): Builder
    {
        return $query->where('status', ShiftStatus::Open->value);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function cashMovements(): HasMany
    {
        return $this->hasMany(CashMovement::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function debtPayments(): HasMany
    {
        return $this->hasMany(DebtPayment::class);
    }

    public function isOpen(): bool
    {
        return $this->status === ShiftStatus::Open;
    }

    public function calculateExpectedCash(): float
    {
        $cashSales = (float) $this->transactions()
            ->where('payment_method', PaymentMethod::Tunai->value)
            ->whereIn('status', [
                TransactionStatus::Completed->value,
                TransactionStatus::Partial->value,
            ])
            ->selectRaw('COALESCE(SUM(paid_amount - change_amount), 0) as total')
            ->value('total');

        $cashDebtPayments = (float) $this->debtPayments()
            ->where('payment_method', PaymentMethod::Tunai->value)
            ->sum('amount');

        $cashIn = (float) $this->cashMovements()
            ->where('type', CashMovementType::In->value)
            ->sum('amount');

        $cashOut = (float) $this->cashMovements()
            ->where('type', CashMovementType::Out->value)
            ->sum('amount');

        return round(
            (float) $this->opening_cash + $cashSales + $cashDebtPayments + $cashIn - $cashOut,
            2
        );
    }
}
