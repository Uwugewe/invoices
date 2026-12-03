<?php

declare(strict_types=1);

namespace App\Invoicing\Domain\Invoice\Entities;

use App\Invoicing\Domain\Correction\Entities\Correction;
use App\Invoicing\Domain\Correction\Services\CorrectionCalculator;
use App\Invoicing\Domain\Correction\ValueObjects\CorrectionChanges;
use App\Invoicing\Domain\Document\Enums\DocumentType;
use App\Invoicing\Domain\Document\Interfaces\DocumentNumbers;
use App\Invoicing\Domain\Document\ValueObjects\AccountId;
use App\Invoicing\Domain\Document\ValueObjects\CalendarDate;
use App\Invoicing\Domain\Document\ValueObjects\Currency;
use App\Invoicing\Domain\Document\ValueObjects\DocumentId;
use App\Invoicing\Domain\Document\ValueObjects\DocumentNumber;
use App\Invoicing\Domain\Document\ValueObjects\DocumentState;
use App\Invoicing\Domain\Document\ValueObjects\NewLine;
use App\Invoicing\Domain\Document\ValueObjects\Party;
use App\Invoicing\Domain\InvariantViolation;
use App\Invoicing\Domain\Invoice\Exceptions\RevisionConflict;
use App\Invoicing\Domain\Shared\Text;

/**
 * Aggregate root of an invoice and its chain of corrections.
 *
 * Holds only what its rules need: the invoice header, the current state (after the latest
 * correction) and the current revision. History is read by queries, not through the aggregate.
 * The repository loads it with a row lock, so corrections of one invoice run one after another.
 */
final class Invoice
{
    private function __construct(
        public readonly DocumentId $id,
        public readonly AccountId $accountId,
        public readonly DocumentNumber $number,
        public readonly CalendarDate $issueDate,
        public readonly CalendarDate $saleDate,
        private DocumentState $current,
        private int $revision,
    ) {
        if ($revision < 0) {
            throw new \LogicException('Revision cannot be negative.');
        }
    }

    /**
     * Issues a new invoice (revision 0). The number is taken last, after every rule has passed.
     *
     * @param  list<NewLine>  $lines
     */
    public static function issue(
        DocumentId $id,
        AccountId $accountId,
        CalendarDate $issueDate,
        CalendarDate $saleDate,
        Party $seller,
        Party $buyer,
        Currency $currency,
        array $lines,
        DocumentNumbers $numbers,
    ): self {
        $state = DocumentState::forNewInvoice($seller, $buyer, $currency, $lines);
        $number = $numbers->next($accountId, DocumentType::Invoice, $issueDate);

        return new self($id, $accountId, $number, $issueDate, $saleDate, $state, 0);
    }

    /**
     * Rehydration from persistence: header of revision 0, state and number of the latest revision.
     */
    public static function fromPersistence(
        DocumentId $id,
        AccountId $accountId,
        DocumentNumber $number,
        CalendarDate $issueDate,
        CalendarDate $saleDate,
        DocumentState $current,
        int $revision,
    ): self {
        return new self($id, $accountId, $number, $issueDate, $saleDate, $current, $revision);
    }

    /**
     * Issues the next correction of this invoice.
     *
     * Order matters: every check runs before the number is taken, so a rejected correction
     * never consumes a number and the numbering counter stays locked as briefly as possible.
     *
     * @throws RevisionConflict when the correction was prepared for an older revision (HTTP 409)
     * @throws InvariantViolation when a business rule is broken (HTTP 422)
     */
    public function correct(
        DocumentId $newCorrectionId,
        int $expectedRevision,
        CalendarDate $issueDate,
        ?string $reason,
        CorrectionChanges $changes,
        DocumentNumbers $numbers,
    ): Correction {
        if ($expectedRevision !== $this->revision) {
            throw RevisionConflict::detected($this->id, $expectedRevision, $this->revision);
        }

        if ($issueDate->isBefore($this->issueDate)) {
            throw InvariantViolation::rule(
                'correction_before_invoice',
                sprintf('A correction cannot be issued before the invoice issue date (%s).', $this->issueDate),
                'issue_date',
            );
        }

        $reason = $reason === null ? null : Text::required($reason, 'reason', Correction::REASON_MAX_LENGTH);
        $outcome = (new CorrectionCalculator)->calculate($this->current, $changes);
        $number = $numbers->next($this->accountId, DocumentType::Correction, $issueDate);

        $this->current = $outcome->after;
        $this->revision++;

        return Correction::issue(
            $newCorrectionId,
            $this->accountId,
            $this->id,
            $this->revision,
            $number,
            $issueDate,
            $reason,
            $outcome,
        );
    }

    public function currentState(): DocumentState
    {
        return $this->current;
    }

    public function revision(): int
    {
        return $this->revision;
    }
}
