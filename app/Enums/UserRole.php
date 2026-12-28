<?php

namespace App\Enums;

enum UserRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Kasir = 'kasir';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Pemilik (Owner)',
            self::Admin => 'Admin',
            self::Kasir => 'Kasir',
        };
    }
}
