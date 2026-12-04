<?php

declare(strict_types=1);

namespace App\Invoicing\Application\DTOs;

use App\Invoicing\Domain\Correction\ValueObjects\CorrectionChanges;
use App\Invoicing\Domain\Document\ValueObjects\AccountId;
use App\Invoicing\Domain\Document\ValueObjects\CalendarDate;
use App\Invoicing\Domain\Document\ValueObjects\DocumentId;

/**
 * Input of the IssueCorrection use case, already turned into domain values.
 */
final readonly class IssueCorrectionInput
{
    public function __construct(
        public AccountId $accountId,
        public string $idempotencyKey,
        public string $requestHash,
        public DocumentId $invoiceId,
        public int $expectedRevision,
        public CalendarDate $issueDate,
        public ?string $reason,
        public CorrectionChanges $changes,
    ) {}
}
