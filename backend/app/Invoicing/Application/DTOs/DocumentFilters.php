<?php

declare(strict_types=1);

namespace App\Invoicing\Application\DTOs;

use App\Invoicing\Domain\Document\Enums\DocumentType;
use App\Invoicing\Domain\Document\ValueObjects\CalendarDate;

/**
 * Search filters. Each one is optional; they can be combined freely. Text filters match
 * a fragment of the name, case-insensitively.
 */
final readonly class DocumentFilters
{
    public function __construct(
        /** Fragment of the buyer name (the seller is always the account itself). */
        public ?string $contractorName = null,
        public ?CalendarDate $issuedFrom = null,
        public ?CalendarDate $issuedTo = null,
        /** Fragment of a line name. */
        public ?string $lineName = null,
        public ?DocumentType $type = null,
    ) {}
}
