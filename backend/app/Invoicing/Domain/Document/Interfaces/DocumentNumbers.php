<?php

declare(strict_types=1);

namespace App\Invoicing\Domain\Document\Interfaces;

use App\Invoicing\Domain\Document\Enums\DocumentType;
use App\Invoicing\Domain\Document\ValueObjects\AccountId;
use App\Invoicing\Domain\Document\ValueObjects\CalendarDate;
use App\Invoicing\Domain\Document\ValueObjects\DocumentNumber;

/**
 * Assigns document numbers. The implementation lives in infrastructure (counter table in PostgreSQL).
 */
interface DocumentNumbers
{
    /**
     * Next number in the account's series for the document type and the month of the issue date.
     * Must be safe under concurrency and must be rolled back together with the transaction,
     * so the numbering has neither duplicates nor gaps.
     */
    public function next(AccountId $accountId, DocumentType $type, CalendarDate $issueDate): DocumentNumber;
}
