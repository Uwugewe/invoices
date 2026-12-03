<?php

declare(strict_types=1);

namespace App\Invoicing\Domain\Correction\ValueObjects;

use App\Invoicing\Domain\Correction\Interfaces\LineChange;
use App\Invoicing\Domain\Document\Enums\VatRate;
use App\Invoicing\Domain\Document\ValueObjects\Quantity;
use App\Invoicing\Domain\Document\ValueObjects\UnitNetPrice;

/**
 * Partial update of an existing line. Null fields stay as they are in the current state.
 */
final readonly class UpdateLine implements LineChange
{
    public function __construct(
        public int $position,
        public ?string $name = null,
        public ?Quantity $quantity = null,
        public ?UnitNetPrice $unitNetPrice = null,
        public ?VatRate $vatRate = null,
    ) {}

    public function isEmpty(): bool
    {
        return $this->name === null
            && $this->quantity === null
            && $this->unitNetPrice === null
            && $this->vatRate === null;
    }
}
