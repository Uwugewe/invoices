<?php

declare(strict_types=1);

namespace App\Invoicing\Domain\Correction\ValueObjects;

use App\Invoicing\Domain\Correction\Enums\LineChangeKind;
use App\Invoicing\Domain\Document\ValueObjects\LineItem;
use App\Invoicing\Domain\Document\ValueObjects\NetVatGross;

/**
 * A line changed by a correction: its state before and after, and the amount difference (after - before).
 */
final readonly class LineDifference
{
    private function __construct(
        public int $position,
        public LineChangeKind $kind,
        public ?LineItem $before,
        public ?LineItem $after,
        public NetVatGross $difference,
    ) {}

    /**
     * Returns null when the line did not change.
     */
    public static function between(?LineItem $before, ?LineItem $after): ?self
    {
        if ($before !== null && $after !== null && $before->hasSameContentAs($after)) {
            return null;
        }

        $line = $after ?? $before ?? throw new \LogicException('At least one side of a line difference must exist.');

        $kind = match (true) {
            $before === null => LineChangeKind::Added,
            $after === null => LineChangeKind::Removed,
            default => LineChangeKind::Modified,
        };

        $difference = ($after?->amounts ?? NetVatGross::zero())->minus($before?->amounts ?? NetVatGross::zero());

        return new self($line->position, $kind, $before, $after, $difference);
    }
}
