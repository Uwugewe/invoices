<?php

declare(strict_types=1);

namespace App\Invoicing\Application\Exceptions;

use App\Invoicing\Domain\Document\ValueObjects\DocumentId;

/**
 * The document (invoice or correction) does not exist or belongs to another account. The HTTP
 * layer maps it to 404 in both cases, so the API does not reveal other accounts' documents.
 */
final class DocumentNotFound extends \RuntimeException
{
    /**
     * Also takes the raw id from the URL: an id that is not a valid document id cannot exist.
     */
    public static function withId(DocumentId|string $documentId): self
    {
        return new self(sprintf('Document %s was not found.', $documentId));
    }
}
