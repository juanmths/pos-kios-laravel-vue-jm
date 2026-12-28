<?php

namespace App\Enums;

enum TransactionStatus: string
{
    case Completed = 'completed';
    case Partial = 'partial';
    case Void = 'void';

    public function label(): string
    {
        return match ($this) {
            self::Completed => 'Lunas',
            self::Partial => 'Sebagian',
            self::Void => 'Dibatalkan',
        };
    }
}
