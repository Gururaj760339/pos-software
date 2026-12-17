<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Stock quantities follow the same rules as Money, at the precision of a
 * decimal(12,3) column (§0.1 "Quantity precision"): accepted as a decimal
 * string (or an int), never passed through a float, normalized and
 * compared with bcmath. More than three decimal places is rejected, never
 * rounded.
 */
final class Quantity
{
    public const SCALE = 3;

    // Largest magnitude a decimal(12,3) column can hold.
    public const MAX = '999999999.999';

    // Up to 9 integer digits + 3 decimals = the limit of a decimal(12,3) column.
    private const PATTERN = '/^\d{1,9}(\.\d{1,3})?$/';

    public static function isValid(mixed $value): bool
    {
        if (is_int($value)) {
            $value = (string) $value;
        }

        return is_string($value) && preg_match(self::PATTERN, $value) === 1;
    }

    /**
     * "5" -> "5.000", "2.5" -> "2.500". Safe to pad with bcadd because
     * isValid() has already guaranteed at most three decimal places.
     */
    public static function normalize(mixed $value): string
    {
        if (! self::isValid($value)) {
            throw new InvalidArgumentException('Invalid quantity.');
        }

        return bcadd((string) $value, '0', self::SCALE);
    }

    /**
     * True if a computed (possibly negative) result still fits a
     * decimal(12,3) column.
     */
    public static function fitsColumn(string $value): bool
    {
        return bccomp($value, self::MAX, self::SCALE) <= 0
            && bccomp($value, '-'.self::MAX, self::SCALE) >= 0;
    }
}
