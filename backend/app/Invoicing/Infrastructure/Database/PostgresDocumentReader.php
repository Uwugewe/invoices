<?php

declare(strict_types=1);

namespace App\Invoicing\Infrastructure\Database;

use App\Invoicing\Application\DTOs\DocumentCursor;
use App\Invoicing\Application\DTOs\DocumentFilters;
use App\Invoicing\Application\DTOs\DocumentPage;
use App\Invoicing\Application\DTOs\DocumentSummary;
use App\Invoicing\Application\DTOs\DocumentView;
use App\Invoicing\Application\Interfaces\DocumentReader;
use App\Invoicing\Domain\Correction\ValueObjects\CorrectionOutcome;
use App\Invoicing\Domain\Document\Enums\DocumentType;
use App\Invoicing\Domain\Document\ValueObjects\AccountId;
use App\Invoicing\Domain\Document\ValueObjects\Amount;
use App\Invoicing\Domain\Document\ValueObjects\CalendarDate;
use App\Invoicing\Domain\Document\ValueObjects\Currency;
use App\Invoicing\Domain\Document\ValueObjects\DocumentId;
use App\Invoicing\Domain\Document\ValueObjects\DocumentNumber;
use App\Invoicing\Domain\Document\ValueObjects\DocumentState;
use App\Invoicing\Domain\Document\ValueObjects\NetVatGross;
use App\Invoicing\Domain\Document\ValueObjects\Nip;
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

    /**
     * One query on `documents` (docs/architecture.md, section 6):
     * - every filter is a condition on the document's own row, so no join can repeat a document
     *   (the join to the invoice row is by primary key, one row per document),
     * - order (issue_date DESC, id DESC) is unique because id is unique,
     * - keyset pagination: the next page starts after the last row of the previous one.
     */
    public function search(AccountId $accountId, DocumentFilters $filters, ?DocumentCursor $after, int $limit): DocumentPage
    {
        $query = $this->db->table('documents as d')
            ->join('documents as i', 'i.id', '=', 'd.invoice_id')
            ->select([
                'd.id', 'd.type', 'd.number', 'd.revision', 'd.invoice_id', 'i.number as invoice_number',
                'd.issue_date', 'd.currency', 'd.buyer_name', 'd.buyer_nip', 'd.total_net', 'd.total_vat',
            ])
            ->where('d.account_id', $accountId->value);

        if ($filters->contractorName !== null) {
            $query->where('d.buyer_name', 'ilike', self::containing($filters->contractorName));
        }

        if ($filters->lineName !== null) {
            $query->where('d.line_names', 'ilike', self::containing($filters->lineName));
        }

        if ($filters->issuedFrom !== null) {
            $query->where('d.issue_date', '>=', $filters->issuedFrom->value);
        }

        if ($filters->issuedTo !== null) {
            $query->where('d.issue_date', '<=', $filters->issuedTo->value);
        }

        if ($filters->type !== null) {
            $query->where('d.type', $filters->type->value);
        }

        if ($after !== null) {
            $query->whereRaw('(d.issue_date, d.id) < (?, ?)', [$after->issueDate->value, $after->id->value]);
        }

        // One row more than requested tells whether there is a next page.
        $rows = $query->orderByDesc('d.issue_date')->orderByDesc('d.id')->limit($limit + 1)->get();

        $documents = $rows->take($limit)->map(static fn (object $row): DocumentSummary => new DocumentSummary(
            DocumentId::of($row->id),
            DocumentType::from($row->type),
            DocumentNumber::of($row->number),
            (int) $row->revision,
            DocumentId::of($row->invoice_id),
            DocumentNumber::of($row->invoice_number),
            CalendarDate::of($row->issue_date),
            Currency::of($row->currency),
            $row->buyer_name,
            Nip::of($row->buyer_nip),
            NetVatGross::of(Amount::of($row->total_net), Amount::of($row->total_vat)),
        ))->values()->all();

        $last = end($documents);
        $next = $rows->count() > $limit && $last !== false ? new DocumentCursor($last->issueDate, $last->id) : null;

        return new DocumentPage($documents, $next);
    }

    /**
     * LIKE pattern matching the fragment anywhere. %, _ and \ typed by the user are matched literally.
     */
    private static function containing(string $fragment): string
    {
        return '%'.addcslashes($fragment, '\\%_').'%';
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
