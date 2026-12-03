<?php

declare(strict_types=1);

namespace App\Invoicing\Domain\Document\ValueObjects;

use App\Invoicing\Domain\InvariantViolation;

/**
 * Content of an invoice at a given revision: parties, currency and lines.
 *
 * Revision 0 is the original invoice; each correction produces the next revision. Every
 * correction stores its resulting state as a snapshot, so any historical state can be read
 * directly, without replaying the chain.
 */
final readonly class DocumentState
{
    public const int MAX_LINES = 1000;

    /** @var array<int, LineItem> keyed and ordered by position */
    public array $lines;

    public DocumentTotals $totals;

    /**
     * @param  iterable<LineItem>  $lines
     * @param  int  $nextPosition  next free position (highest position ever assigned + 1)
     */
    private function __construct(
        public Party $seller,
        public Party $buyer,
        public Currency $currency,
        iterable $lines,
        public int $nextPosition,
    ) {
        $byPosition = [];

        foreach ($lines as $line) {
            if (isset($byPosition[$line->position])) {
                throw InvariantViolation::rule('duplicate_line_position', sprintf('Line position %d is used more than once.', $line->position), 'lines');
            }

            if ($line->position >= $nextPosition) {
                throw new \LogicException(sprintf('Line position %d must be lower than the next free position %d.', $line->position, $nextPosition));
            }

            $byPosition[$line->position] = $line;
        }

        if (count($byPosition) > self::MAX_LINES) {
            throw InvariantViolation::rule('too_many_lines', sprintf('A document can contain at most %d lines.', self::MAX_LINES), 'lines');
        }

        ksort($byPosition);

        $this->lines = $byPosition;
        $this->totals = DocumentTotals::ofLines($byPosition);
    }

    /**
     * State of a newly issued invoice. Lines get positions 1..n in the order given.
     *
     * @param  list<NewLine>  $lines
     */
    public static function forNewInvoice(Party $seller, Party $buyer, Currency $currency, array $lines): self
    {
        if ($lines === []) {
            throw InvariantViolation::rule('invoice_without_lines', 'An invoice must contain at least one line.', 'lines');
        }

        $items = [];
        $position = 1;

        foreach ($lines as $line) {
            $items[] = LineItem::fromNewLine($position++, $line);
        }

        return new self($seller, $buyer, $currency, $items, $position);
    }

    /**
     * Rehydration from persistence.
     *
     * @param  iterable<LineItem>  $lines
     */
    public static function fromPersistence(Party $seller, Party $buyer, Currency $currency, iterable $lines, int $nextPosition): self
    {
        return new self($seller, $buyer, $currency, $lines, $nextPosition);
    }

    /**
     * @param  iterable<LineItem>  $lines
     */
    public function withContent(Party $buyer, iterable $lines, int $nextPosition): self
    {
        if ($nextPosition < $this->nextPosition) {
            throw new \LogicException('Line positions must never be reused.');
        }

        return new self($this->seller, $buyer, $this->currency, $lines, $nextPosition);
    }

    public function line(int $position): ?LineItem
    {
        return $this->lines[$position] ?? null;
    }

    public function hasSameContentAs(self $other): bool
    {
        if (! $this->seller->equals($other->seller)
            || ! $this->buyer->equals($other->buyer)
            || ! $this->currency->equals($other->currency)
            || array_keys($this->lines) !== array_keys($other->lines)
        ) {
            return false;
        }

        foreach ($this->lines as $position => $line) {
            if (! $line->hasSameContentAs($other->lines[$position])) {
                return false;
            }
        }

        return true;
    }
}
