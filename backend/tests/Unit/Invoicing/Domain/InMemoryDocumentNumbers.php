<?php

declare(strict_types=1);

namespace Tests\Unit\Invoicing\Domain;

use App\Invoicing\Domain\Document\Enums\DocumentType;
use App\Invoicing\Domain\Document\Interfaces\DocumentNumbers;
use App\Invoicing\Domain\Document\ValueObjects\AccountId;
use App\Invoicing\Domain\Document\ValueObjects\CalendarDate;
use App\Invoicing\Domain\Document\ValueObjects\DocumentNumber;

/**
 * Test double of the numbering counter: one series per account, document type and month.
 */
final class InMemoryDocumentNumbers implements DocumentNumbers
{
    /** @var array<string, int> */
    private array $counters = [];

    public int $issued = 0;

    public function next(AccountId $accountId, DocumentType $type, CalendarDate $issueDate): DocumentNumber
    {
        $series = sprintf('%s|%s|%s', $accountId, $type->value, $issueDate->period());
        $this->counters[$series] = ($this->counters[$series] ?? 0) + 1;
        $this->issued++;

        return DocumentNumber::inSeries($type, $issueDate, $this->counters[$series]);
    }
}
