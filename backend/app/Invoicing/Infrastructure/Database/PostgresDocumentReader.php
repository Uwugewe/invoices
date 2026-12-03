<?php

declare(strict_types=1);

namespace App\Invoicing\Infrastructure\Database;

use App\Invoicing\Application\DTOs\DocumentView;
use App\Invoicing\Application\Interfaces\DocumentReader;
use App\Invoicing\Domain\Document\Enums\DocumentType;
use App\Invoicing\Domain\Document\ValueObjects\AccountId;
use App\Invoicing\Domain\Document\ValueObjects\CalendarDate;
use App\Invoicing\Domain\Document\ValueObjects\DocumentId;
use App\Invoicing\Domain\Document\ValueObjects\DocumentNumber;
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

        $lines = $this->db->select(
            'SELECT * FROM document_lines WHERE document_id = ? ORDER BY position',
            [$document->id],
        );

        return new DocumentView(
            DocumentId::of($document->id),
            DocumentType::from($document->type),
            DocumentNumber::of($document->number),
            (int) $document->revision,
            DocumentId::of($document->invoice_id),
            CalendarDate::of($document->issue_date),
            $document->sale_date === null ? null : CalendarDate::of($document->sale_date),
            $document->reason,
            $this->rows->state($document, $lines),
        );
    }
}
