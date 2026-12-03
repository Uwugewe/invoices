<?php

declare(strict_types=1);

namespace App\Invoicing\Infrastructure\Database;

use App\Invoicing\Domain\Correction\Entities\Correction;
use App\Invoicing\Domain\Document\Enums\DocumentType;
use App\Invoicing\Domain\Document\ValueObjects\AccountId;
use App\Invoicing\Domain\Document\ValueObjects\CalendarDate;
use App\Invoicing\Domain\Document\ValueObjects\DocumentId;
use App\Invoicing\Domain\Document\ValueObjects\DocumentNumber;
use App\Invoicing\Domain\Invoice\Entities\Invoice;
use App\Invoicing\Domain\Invoice\Exceptions\InvoiceNotFound;
use App\Invoicing\Domain\Invoice\Interfaces\InvoiceRepository;
use Illuminate\Database\ConnectionInterface;

/**
 * Invoice aggregate in PostgreSQL. Documents are only inserted, never updated (docs/schema.md).
 */
final readonly class PostgresInvoiceRepository implements InvoiceRepository
{
    public function __construct(
        private ConnectionInterface $db,
        private DocumentRows $rows,
    ) {}

    public function getForCorrection(AccountId $accountId, DocumentId $invoiceId): Invoice
    {
        // A concurrent correction of the same invoice holds the lock for milliseconds;
        // do not wait forever if something goes wrong.
        $this->db->statement("SET LOCAL lock_timeout = '5s'");

        $invoice = $this->db->selectOne(
            "SELECT id, number, issue_date, sale_date FROM documents
             WHERE id = ? AND account_id = ? AND type = 'invoice'
             FOR UPDATE",
            [$invoiceId->value, $accountId->value],
        );

        if ($invoice === null) {
            throw InvoiceNotFound::withId($invoiceId);
        }

        $latest = $this->db->selectOne(
            'SELECT * FROM documents WHERE invoice_id = ? ORDER BY revision DESC LIMIT 1',
            [$invoiceId->value],
        );

        $lines = $this->db->select(
            'SELECT * FROM document_lines WHERE document_id = ? ORDER BY position',
            [$latest->id],
        );

        return Invoice::fromPersistence(
            $invoiceId,
            $accountId,
            DocumentNumber::of($invoice->number),
            CalendarDate::of($invoice->issue_date),
            CalendarDate::of($invoice->sale_date),
            $this->rows->state($latest, $lines),
            (int) $latest->revision,
        );
    }

    public function add(Invoice $invoice): void
    {
        $state = $invoice->currentState();

        $this->db->table('documents')->insert([
            'id' => $invoice->id->value,
            'account_id' => $invoice->accountId->value,
            'type' => DocumentType::Invoice->value,
            'invoice_id' => $invoice->id->value,
            'revision' => $invoice->revision(),
            'number' => $invoice->number->value,
            'issue_date' => $invoice->issueDate->value,
            'sale_date' => $invoice->saleDate->value,
            'reason' => null,
            ...$this->rows->stateColumns($state),
        ]);

        $this->db->table('document_lines')->insert($this->rows->lineRows($invoice->id, $state));
    }

    public function addCorrection(Correction $correction): void
    {
        $state = $correction->state();

        $this->db->table('documents')->insert([
            'id' => $correction->id->value,
            'account_id' => $correction->accountId->value,
            'type' => DocumentType::Correction->value,
            'invoice_id' => $correction->invoiceId->value,
            'revision' => $correction->revision,
            'number' => $correction->number->value,
            'issue_date' => $correction->issueDate->value,
            'sale_date' => null,
            'reason' => $correction->reason,
            ...$this->rows->stateColumns($state),
        ]);

        // A correction "to zero" has no lines; inserting an empty list is a no-op.
        $this->db->table('document_lines')->insert($this->rows->lineRows($correction->id, $state));
    }
}
