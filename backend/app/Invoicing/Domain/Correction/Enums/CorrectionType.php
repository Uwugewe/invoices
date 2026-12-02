<?php

declare(strict_types=1);

namespace App\Invoicing\Domain\Correction\Enums;

use App\Invoicing\Domain\Correction\ValueObjects\LineDifference;
use App\Invoicing\Domain\Document\ValueObjects\DocumentTotals;

enum CorrectionType: string
{
    /** Gross total goes up. */
    case Increase = 'increase';

    /** Gross total goes down. */
    case Decrease = 'decrease';

    /** Line amounts change but the gross total stays the same (e.g. VAT rate change offset by price). */
    case Neutral = 'neutral';

    /** No amount changes at all: only buyer data or line names. */
    case NonFinancial = 'non_financial';

    /**
     * @param  list<LineDifference>  $lineDifferences
     */
    public static function classify(array $lineDifferences, DocumentTotals $difference): self
    {
        $hasFinancialChange = false;

        foreach ($lineDifferences as $line) {
            if (! $line->difference->isZero()) {
                $hasFinancialChange = true;

                break;
            }
        }

        if (! $hasFinancialChange) {
            return self::NonFinancial;
        }

        $gross = $difference->total->gross;

        return match (true) {
            $gross->isPositive() => self::Increase,
            $gross->isNegative() => self::Decrease,
            default => self::Neutral,
        };
    }
}
