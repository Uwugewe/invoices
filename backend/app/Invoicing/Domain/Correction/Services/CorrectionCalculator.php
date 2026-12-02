<?php

declare(strict_types=1);

namespace App\Invoicing\Domain\Correction\Services;

use App\Invoicing\Domain\Correction\ValueObjects\AddLine;
use App\Invoicing\Domain\Correction\ValueObjects\CorrectionChanges;
use App\Invoicing\Domain\Correction\ValueObjects\CorrectionOutcome;
use App\Invoicing\Domain\Correction\ValueObjects\RemoveLine;
use App\Invoicing\Domain\Correction\ValueObjects\UpdateLine;
use App\Invoicing\Domain\Document\ValueObjects\DocumentState;
use App\Invoicing\Domain\Document\ValueObjects\LineItem;
use App\Invoicing\Domain\InvariantViolation;

/**
 * Applies correction changes to the current state of an invoice (the state after all previous
 * corrections) and computes the resulting state and differences. Pure: no I/O, no clock.
 */
final class CorrectionCalculator
{
    public function calculate(DocumentState $current, CorrectionChanges $changes): CorrectionOutcome
    {
        $buyer = $current->buyer;

        if ($changes->buyerName !== null) {
            $buyer = $buyer->withName($changes->buyerName);
        }

        if ($changes->buyerAddress !== null) {
            $buyer = $buyer->withAddress($changes->buyerAddress);
        }

        $lines = $current->lines;
        $nextPosition = $current->nextPosition;
        $touchedPositions = [];

        foreach ($changes->lineChanges as $change) {
            if ($change instanceof AddLine) {
                $lines[$nextPosition] = LineItem::fromNewLine($nextPosition, $change->line);
                $nextPosition++;

                continue;
            }

            if (! $change instanceof UpdateLine && ! $change instanceof RemoveLine) {
                throw new \LogicException(sprintf('Unsupported line change: %s', $change::class));
            }

            $position = $change->position;

            if ($current->line($position) === null) {
                throw InvariantViolation::rule(
                    'line_not_found',
                    sprintf('Line at position %d does not exist in the current state of the invoice.', $position),
                    'lines',
                );
            }

            if (isset($touchedPositions[$position])) {
                throw InvariantViolation::rule(
                    'duplicate_line_change',
                    sprintf('Line at position %d is changed more than once in a single correction.', $position),
                    'lines',
                );
            }

            $touchedPositions[$position] = true;

            if ($change instanceof RemoveLine) {
                unset($lines[$position]);

                continue;
            }

            if ($change->isEmpty()) {
                throw InvariantViolation::rule(
                    'empty_line_change',
                    sprintf('Update of line %d does not specify any field.', $position),
                    'lines',
                );
            }

            $lines[$position] = $lines[$position]->with(
                $change->name,
                $change->quantity,
                $change->unitNetPrice,
                $change->vatRate,
            );
        }

        $after = $current->withContent($buyer, $lines, $nextPosition);

        if ($after->hasSameContentAs($current)) {
            throw InvariantViolation::rule(
                'correction_without_changes',
                'The correction does not change anything compared to the current state of the invoice.',
            );
        }

        return CorrectionOutcome::between($current, $after);
    }
}
