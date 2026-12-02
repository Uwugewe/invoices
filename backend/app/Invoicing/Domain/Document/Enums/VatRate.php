<?php

declare(strict_types=1);

namespace App\Invoicing\Domain\Document\Enums;

use Brick\Math\BigDecimal;

/**
 * Polish VAT rates (simplified). "zw" (exempt) and "np" (not subject to VAT) are taxed at 0%,
 * but are separate categories in the VAT breakdown, so they are distinct from the 0% rate.
 */
enum VatRate: string
{
    case Rate23 = '23';
    case Rate8 = '8';
    case Rate5 = '5';
    case Rate0 = '0';
    case Exempt = 'zw';
    case NotSubject = 'np';

    public function percent(): BigDecimal
    {
        return match ($this) {
            self::Rate23 => BigDecimal::of(23),
            self::Rate8 => BigDecimal::of(8),
            self::Rate5 => BigDecimal::of(5),
            self::Rate0, self::Exempt, self::NotSubject => BigDecimal::zero(),
        };
    }
}
