<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * The one shared definition of a valid monetary input and its canonical
 * form. Money is never passed through a PHP float: it is accepted as a
 * decimal string (or an int), checked against a strict pattern, and
 * normalized with bcmath. Anything with more than two decimal places is
 * rejected, never rounded.
 */
final class Money
{
    public const SCALE = 2;

    // Up to 10 integer digits + 2 decimals = the limit of a decimal(12,2) column.
    private const PATTERN = '/^\d{1,10}(\.\d{1,2})?$/';

    public static function isValid(mixed $value): bool
    {
        if (is_int($value)) {
            $value = (string) $value;
        }

        return is_string($value) && preg_match(self::PATTERN, $value) === 1;
    }

    /**
     * "100" -> "100.00", "100.5" -> "100.50". Safe to pad with bcadd because
     * isValid() has already guaranteed at most two decimal places.
     */
    public static function normalize(mixed $value): string
    {
        if (! self::isValid($value)) {
            throw new InvalidArgumentException('Invalid monetary amount.');
        }

        return bcadd((string) $value, '0', self::SCALE);
    }
}
