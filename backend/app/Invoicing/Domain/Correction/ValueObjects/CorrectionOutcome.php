<?php

declare(strict_types=1);

namespace App\Invoicing\Domain\Correction\ValueObjects;

use App\Invoicing\Domain\Correction\Enums\CorrectionType;
use App\Invoicing\Domain\Document\ValueObjects\DocumentState;
use App\Invoicing\Domain\Document\ValueObjects\DocumentTotals;

/**
 * Result of applying a correction: state before and after, changed lines and the totals difference.
 */
final readonly class CorrectionOutcome
{
    /**
     * @param  list<LineDifference>  $lineDifferences
     */
    private function __construct(
        public DocumentState $before,
        public DocumentState $after,
        public array $lineDifferences,
        public DocumentTotals $difference,
        public CorrectionType $type,
    ) {}

    public static function between(DocumentState $before, DocumentState $after): self
    {
        $positions = array_unique([...array_keys($before->lines), ...array_keys($after->lines)]);
        sort($positions);

        $lineDifferences = [];

        foreach ($positions as $position) {
            $difference = LineDifference::between($before->line($position), $after->line($position));

            if ($difference !== null) {
                $lineDifferences[] = $difference;
            }
        }

        $totalsDifference = $after->totals->minus($before->totals);

        return new self(
            $before,
            $after,
            $lineDifferences,
            $totalsDifference,
            CorrectionType::classify($lineDifferences, $totalsDifference),
        );
    }

    public function buyerChanged(): bool
    {
        return ! $this->before->buyer->equals($this->after->buyer);
    }
}
