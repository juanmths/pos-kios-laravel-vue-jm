<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Throwable;

class AppSetting extends Model
{
    public const KEY_KASIR_CAN_ADD_PRODUCT = 'kasir_can_add_product';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'key',
        'value',
    ];

    public static function getBool(string $key, bool $default = false): bool
    {
        try {
            if (! Schema::hasTable('app_settings')) {
                return $default;
            }

            $value = static::query()->where('key', $key)->value('value');

            if ($value === null) {
                return $default;
            }

            return in_array(strtolower(trim((string) $value)), ['1', 'true', 'yes', 'on'], true);
        } catch (Throwable) {
            return $default;
        }
    }

    public static function setBool(string $key, bool $value): void
    {
        static::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value ? '1' : '0']
        );
    }
}
