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
    /**
     * Also takes the raw id from the URL: an id that is not a valid document id cannot exist.
     */
    public static function withId(DocumentId|string $invoiceId): self
    {
        return new self(sprintf('Invoice %s was not found.', $invoiceId));
    }
}
