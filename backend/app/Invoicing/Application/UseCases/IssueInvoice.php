<?php

declare(strict_types=1);

namespace App\Invoicing\Application\UseCases;

use App\Invoicing\Application\DTOs\IssueInvoiceInput;
use App\Invoicing\Application\Interfaces\IdempotencyKeys;
use App\Invoicing\Domain\Document\Interfaces\DocumentNumbers;
use App\Invoicing\Domain\Document\ValueObjects\DocumentId;
use App\Invoicing\Domain\Invoice\Entities\Invoice;
use App\Invoicing\Domain\Invoice\Interfaces\InvoiceRepository;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Str;

/**
 * Issues an invoice. Idempotency key, number and document are written in one transaction,
 * so a retried request never creates a duplicate and a failed one leaves no gap in numbering.
 */
final readonly class IssueInvoice
{
    public function __construct(
        private ConnectionInterface $db,
        private InvoiceRepository $invoices,
        private DocumentNumbers $numbers,
        private IdempotencyKeys $idempotencyKeys,
    ) {}

    /**
     * Returns the id of the issued invoice. A repeated request with the same Idempotency-Key
     * returns the id of the invoice issued the first time.
     */
    public function handle(IssueInvoiceInput $input): DocumentId
    {
        return $this->db->transaction(function () use ($input): DocumentId {
            $existing = $this->idempotencyKeys->reserve($input->accountId, $input->idempotencyKey, $input->requestHash);

            if ($existing !== null) {
                return $existing;
            }

            $invoice = Invoice::issue(
                DocumentId::of((string) Str::uuid7()),
                $input->accountId,
                $input->issueDate,
                $input->saleDate,
                $input->seller,
                $input->buyer,
                $input->currency,
                $input->lines,
                $this->numbers,
            );

            $this->invoices->add($invoice);
            $this->idempotencyKeys->complete($input->accountId, $input->idempotencyKey, $invoice->id);

            return $invoice->id;
        });
    }
}
