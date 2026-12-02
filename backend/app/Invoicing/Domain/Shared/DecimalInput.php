<?php

declare(strict_types=1);

namespace App\Invoicing\Domain\Shared;

use App\Invoicing\Domain\InvariantViolation;
use Brick\Math\BigDecimal;

/**
 * Strict parser for decimal strings. Floats, exponent notation and thousand separators are rejected
 * on purpose: money and quantities never pass through binary floating point.
 */
final class DecimalInput
{
    private const string PATTERN = '/^-?\d{1,18}(\.\d{1,18})?$/';

    public static function parse(string $value, string $field): BigDecimal
    {
        $value = trim($value);

        if (preg_match(self::PATTERN, $value) !== 1) {
            throw InvariantViolation::invalidValue($field, sprintf('"%s" is not a valid decimal number.', $value));
        }

        return BigDecimal::of($value);
    }
}
