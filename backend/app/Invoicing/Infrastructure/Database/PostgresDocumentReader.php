<?php

declare(strict_types=1);

namespace App\Invoicing\Infrastructure\Database;

use App\Invoicing\Application\DTOs\DocumentView;
use App\Invoicing\Application\Interfaces\DocumentReader;
use App\Invoicing\Domain\Correction\ValueObjects\CorrectionOutcome;
use App\Invoicing\Domain\Document\Enums\DocumentType;
use App\Invoicing\Domain\Document\ValueObjects\AccountId;
use App\Invoicing\Domain\Document\ValueObjects\CalendarDate;
use App\Invoicing\Domain\Document\ValueObjects\DocumentId;
use App\Invoicing\Domain\Document\ValueObjects\DocumentNumber;
use App\Invoicing\Domain\Document\ValueObjects\DocumentState;
use Illuminate\Database\ConnectionInterface;

/**
 * Reads stored documents straight from the tables, without the aggregate and without locks.
 *
 * Responses are always built from stored rows, so a replayed request (same Idempotency-Key)
 * returns exactly what the first request returned, even if corrections were issued since.
 */
final readonly class PostgresDocumentReader implements DocumentReader
{
    public function __construct(
        private ConnectionInterface $db,
        private DocumentRows $rows,
    ) {}

    public function find(AccountId $accountId, DocumentId $id): ?DocumentView
    {
        $document = $this->db->selectOne(
            'SELECT * FROM documents WHERE id = ? AND account_id = ?',
            [$id->value, $accountId->value],
        );

        if ($document === null) {
            return null;
        }

        $type = DocumentType::from($document->type);
        $state = $this->state($document);
        $invoiceNumber = null;
        $correction = null;

        if ($type === DocumentType::Correction) {
            // Differences are not stored: they are recomputed from the stored states of revisions n-1 and n.
            $previous = $this->revision($document->invoice_id, (int) $document->revision - 1);
            $correction = CorrectionOutcome::between($this->state($previous), $state);
            $invoiceNumber = DocumentNumber::of($this->revision($document->invoice_id, 0)->number);
        }

        return new DocumentView(
            DocumentId::of($document->id),
            $type,
            DocumentNumber::of($document->number),
            (int) $document->revision,
            DocumentId::of($document->invoice_id),
            CalendarDate::of($document->issue_date),
            $document->sale_date === null ? null : CalendarDate::of($document->sale_date),
            $document->reason,
            $state,
            $invoiceNumber,
            $correction,
        );
    }

    private function state(object $document): DocumentState
    {
        $lines = $this->db->select(
            'SELECT * FROM document_lines WHERE document_id = ? ORDER BY position',
            [$document->id],
        );

        return $this->rows->state($document, $lines);
    }

    /**
     * A document of the invoice's chain by revision (0 = the invoice itself).
     */
    private function revision(string $invoiceId, int $revision): object
    {
        return $this->db->selectOne(
            'SELECT * FROM documents WHERE invoice_id = ? AND revision = ?',
            [$invoiceId, $revision],
        ) ?? throw new \UnexpectedValueException(sprintf('Revision %d of invoice %s is missing.', $revision, $invoiceId));
    }
}
