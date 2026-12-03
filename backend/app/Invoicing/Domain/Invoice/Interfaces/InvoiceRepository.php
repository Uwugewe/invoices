<?php

declare(strict_types=1);

namespace App\Invoicing\Domain\Invoice\Interfaces;

use App\Invoicing\Domain\Correction\Entities\Correction;
use App\Invoicing\Domain\Document\ValueObjects\AccountId;
use App\Invoicing\Domain\Document\ValueObjects\DocumentId;
use App\Invoicing\Domain\Invoice\Entities\Invoice;
use App\Invoicing\Domain\Invoice\Exceptions\InvoiceNotFound;

/**
 * Persistence of the Invoice aggregate. The implementation lives in infrastructure (PostgreSQL).
 * Documents are only ever added, never updated.
 */
interface InvoiceRepository
{
    /**
     * Loads the invoice (header, current state, revision) and locks it until the end of the
     * transaction, so concurrent corrections of the same invoice run one after another.
     *
     * @throws InvoiceNotFound when the invoice does not exist or belongs to another account
     */
    public function getForCorrection(AccountId $accountId, DocumentId $invoiceId): Invoice;

    /**
     * Stores a newly issued invoice (revision 0) with its lines.
     */
    public function add(Invoice $invoice): void;

    /**
     * Stores a newly issued correction (the next revision) with the lines of its resulting state.
     */
    public function addCorrection(Correction $correction): void;
}
