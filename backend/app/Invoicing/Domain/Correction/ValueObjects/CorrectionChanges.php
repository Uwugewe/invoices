<?php

declare(strict_types=1);

namespace App\Invoicing\Domain\Correction\ValueObjects;

use App\Invoicing\Domain\Correction\Interfaces\LineChange;
use App\Invoicing\Domain\Document\ValueObjects\Address;

/**
 * What a correction changes, relative to the current state of the invoice.
 * The buyer NIP and the seller cannot be changed by a correction.
 */
final readonly class CorrectionChanges
{
    /**
     * @param  list<LineChange>  $lineChanges
     */
    public function __construct(
        public ?string $buyerName = null,
        public ?Address $buyerAddress = null,
        public array $lineChanges = [],
    ) {}
}
