<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The single settings row (id = 1 by convention, §3.2.3).
 */
class Setting extends Model
{
    private const SINGLETON_ID = 1;

    protected function casts(): array
    {
        return [
            'allow_negative_stock' => 'boolean',
            'allow_negative_account_balance' => 'boolean',
        ];
    }

    /**
     * Negative stock is blocked unless explicitly enabled (§0.1). A missing
     * settings row therefore means "blocked", never "allowed".
     */
    public static function allowsNegativeStock(): bool
    {
        return (bool) static::query()->whereKey(self::SINGLETON_ID)->value('allow_negative_stock');
    }
}
