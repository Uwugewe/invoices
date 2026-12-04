<?php

declare(strict_types=1);

namespace App\Invoicing\Application\DTOs;

use App\Invoicing\Domain\Correction\ValueObjects\CorrectionOutcome;
use App\Invoicing\Domain\Document\Enums\DocumentType;
use App\Invoicing\Domain\Document\ValueObjects\CalendarDate;
use App\Invoicing\Domain\Document\ValueObjects\DocumentId;
use App\Invoicing\Domain\Document\ValueObjects\DocumentNumber;
use App\Invoicing\Domain\Document\ValueObjects\DocumentState;

/**
 * A stored document (one revision) as returned by the API. Data only: no rules, no behaviour.
 */
final readonly class DocumentView
{
    public function __construct(
        public DocumentId $id,
        public DocumentType $type,
        public DocumentNumber $number,
        public int $revision,
        public DocumentId $invoiceId,
        public CalendarDate $issueDate,
        public ?CalendarDate $saleDate,
        public ?string $reason,
        public DocumentState $state,
        /** Number of the corrected invoice; null for an invoice. */
        public ?DocumentNumber $invoiceNumber = null,
        /** What the correction changed: state of revision n-1 compared with revision n; null for an invoice. */
        public ?CorrectionOutcome $correction = null,
    ) {}
}
