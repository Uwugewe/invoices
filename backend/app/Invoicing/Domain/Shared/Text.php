<?php

declare(strict_types=1);

namespace App\Invoicing\Domain\Shared;

use App\Invoicing\Domain\InvariantViolation;

/**
 * Normalisation of free-text fields: trimmed, inner whitespace collapsed, length checked.
 */
final class Text
{
    public static function required(string $value, string $field, int $maxLength): string
    {
        $normalized = preg_replace('/\s+/u', ' ', $value);

        if ($normalized === null) {
            throw InvariantViolation::invalidValue($field, 'Value is not valid UTF-8 text.');
        }

        $normalized = trim($normalized);

        if ($normalized === '') {
            throw InvariantViolation::invalidValue($field, 'Value must not be empty.');
        }

        if (mb_strlen($normalized) > $maxLength) {
            throw InvariantViolation::invalidValue($field, sprintf('Value must not exceed %d characters.', $maxLength));
        }

        return $normalized;
    }
}
