<?php

namespace App\Enums;

enum StockMovementType: string
{
    case Sale = 'sale';
    case Purchase = 'purchase';
    case Adjustment = 'adjustment';
    case Return = 'return';

    public function label(): string
    {
        return match ($this) {
            self::Sale => 'Penjualan',
            self::Purchase => 'Kulakan',
            self::Adjustment => 'Stok Opname',
            self::Return => 'Retur',
        };
    }
}
