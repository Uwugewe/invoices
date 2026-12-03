<?php

declare(strict_types=1);

namespace App\Invoicing\Domain\Invoice\Exceptions;

use App\Invoicing\Domain\Document\ValueObjects\DocumentId;

/**
 * The invoice does not exist or belongs to another account. The HTTP layer maps it to 404
 * in both cases, so the API does not reveal other accounts' documents.
 */
final class InvoiceNotFound extends \RuntimeException
{
    public static function withId(DocumentId $invoiceId): self
    {
        return new self(sprintf('Invoice %s was not found.', $invoiceId));
    }
}
