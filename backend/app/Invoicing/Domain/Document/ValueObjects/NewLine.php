<?php

declare(strict_types=1);

namespace App\Invoicing\Domain\Document\ValueObjects;

use App\Invoicing\Domain\Document\Enums\VatRate;
use App\Invoicing\Domain\Shared\Text;

/**
 * Line data before a position is assigned (a new invoice line or a line added by a correction).
 */
final readonly class NewLine
{
    public string $name;

    public function __construct(
        string $name,
        public Quantity $quantity,
        public UnitNetPrice $unitNetPrice,
        public VatRate $vatRate,
    ) {
        $this->name = Text::required($name, 'line.name', LineItem::NAME_MAX_LENGTH);
    }
}
