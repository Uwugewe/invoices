<?php

declare(strict_types=1);

namespace App\Invoicing\Domain\Invoice\Exceptions;

use App\Invoicing\Domain\Document\ValueObjects\DocumentId;

/**
 * The correction was prepared for an older revision of the invoice: someone issued another
 * correction in the meantime. The HTTP layer maps it to 409 Conflict.
 */
final class RevisionConflict extends \RuntimeException
{
    private function __construct(
        public readonly int $expectedRevision,
        public readonly int $currentRevision,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function detected(DocumentId $invoiceId, int $expectedRevision, int $currentRevision): self
    {
        return new self(
            $expectedRevision,
            $currentRevision,
            sprintf(
                'Invoice %s is at revision %d, but the correction was prepared for revision %d. Reload the invoice and try again.',
                $invoiceId,
                $currentRevision,
                $expectedRevision,
            ),
        );
    }
}
