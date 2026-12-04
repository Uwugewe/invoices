<?php

declare(strict_types=1);

namespace App\Invoicing\Application\DTOs;

use App\Invoicing\Domain\Document\Enums\DocumentType;
use App\Invoicing\Domain\Document\ValueObjects\CalendarDate;
use App\Invoicing\Domain\Document\ValueObjects\Currency;
use App\Invoicing\Domain\Document\ValueObjects\DocumentId;
use App\Invoicing\Domain\Document\ValueObjects\DocumentNumber;
use App\Invoicing\Domain\Document\ValueObjects\NetVatGross;
use App\Invoicing\Domain\Document\ValueObjects\Nip;

/**
 * A document in search results: header, buyer and totals, without lines. Everything comes from
 * the `documents` row itself, so a page of results is a single query.
 */
final readonly class DocumentSummary
{
    public function __construct(
        public DocumentId $id,
        public DocumentType $type,
        public DocumentNumber $number,
        public int $revision,
        public DocumentId $invoiceId,
        /** Number of the invoice the document belongs to; for an invoice its own number. */
        public DocumentNumber $invoiceNumber,
        public CalendarDate $issueDate,
        public Currency $currency,
        public string $buyerName,
        public Nip $buyerNip,
        public NetVatGross $totals,
    ) {}
}
