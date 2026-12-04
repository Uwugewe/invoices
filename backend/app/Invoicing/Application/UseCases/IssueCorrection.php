<?php

declare(strict_types=1);

namespace App\Invoicing\Application\UseCases;

use App\Invoicing\Application\DTOs\IssueCorrectionInput;
use App\Invoicing\Application\Interfaces\IdempotencyKeys;
use App\Invoicing\Domain\Document\Interfaces\DocumentNumbers;
use App\Invoicing\Domain\Document\ValueObjects\DocumentId;
use App\Invoicing\Domain\Invoice\Interfaces\InvoiceRepository;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Str;

/**
 * Issues a correction of an invoice.
 *
 * The invoice is loaded with a row lock held until the end of the transaction, so corrections
 * of the same invoice run one after another, each on the state left by the previous one.
 * Idempotency key, number and document are written in the same transaction.
 *
 * Lock order is always: idempotency key → invoice row → number counter (as in IssueInvoice,
 * which takes no invoice lock), so two transactions never wait for each other in a circle.
 */
final readonly class IssueCorrection
{
    public function __construct(
        private ConnectionInterface $db,
        private InvoiceRepository $invoices,
        private DocumentNumbers $numbers,
        private IdempotencyKeys $idempotencyKeys,
    ) {}

    /**
     * Returns the id of the issued correction. A repeated request with the same Idempotency-Key
     * returns the id of the correction issued the first time; expected_revision is not checked
     * again, because the retried request already succeeded.
     */
    public function handle(IssueCorrectionInput $input): DocumentId
    {
        return $this->db->transaction(function () use ($input): DocumentId {
            $existing = $this->idempotencyKeys->reserve($input->accountId, $input->idempotencyKey, $input->requestHash);

            if ($existing !== null) {
                return $existing;
            }

            $invoice = $this->invoices->getForCorrection($input->accountId, $input->invoiceId);

            $correction = $invoice->correct(
                DocumentId::of((string) Str::uuid7()),
                $input->expectedRevision,
                $input->issueDate,
                $input->reason,
                $input->changes,
                $this->numbers,
            );

            $this->invoices->addCorrection($correction);
            $this->idempotencyKeys->complete($input->accountId, $input->idempotencyKey, $correction->id);

            return $correction->id;
        });
    }
}
