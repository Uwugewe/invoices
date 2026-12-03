<?php

declare(strict_types=1);

namespace App\Invoicing\Application\DTOs;

use App\Invoicing\Domain\Document\ValueObjects\AccountId;
use App\Invoicing\Domain\Document\ValueObjects\CalendarDate;
use App\Invoicing\Domain\Document\ValueObjects\Currency;
use App\Invoicing\Domain\Document\ValueObjects\NewLine;
use App\Invoicing\Domain\Document\ValueObjects\Party;

/**
 * Request to issue an invoice, already translated from HTTP into domain values.
 */
final readonly class IssueInvoiceInput
{
    /**
     * @param  list<NewLine>  $lines
     */
    public function __construct(
        public AccountId $accountId,
        public string $idempotencyKey,
        public string $requestHash,
        public CalendarDate $issueDate,
        public CalendarDate $saleDate,
        public Party $seller,
        public Party $buyer,
        public Currency $currency,
        public array $lines,
    ) {}
}
