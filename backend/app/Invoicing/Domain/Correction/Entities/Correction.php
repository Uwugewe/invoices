<?php

declare(strict_types=1);

namespace App\Invoicing\Domain\Correction\Entities;

use App\Invoicing\Domain\Correction\Enums\CorrectionType;
use App\Invoicing\Domain\Correction\ValueObjects\CorrectionOutcome;
use App\Invoicing\Domain\Document\ValueObjects\AccountId;
use App\Invoicing\Domain\Document\ValueObjects\CalendarDate;
use App\Invoicing\Domain\Document\ValueObjects\DocumentId;
use App\Invoicing\Domain\Document\ValueObjects\DocumentNumber;
use App\Invoicing\Domain\Document\ValueObjects\DocumentState;
use App\Invoicing\Domain\Shared\Text;

/**
 * A correction document: its own id, number and issue date, linked to the original invoice.
 *
 * An entity (it has identity) that never changes after it is issued, hence readonly.
 */
final readonly class Correction
{
    public const int REASON_MAX_LENGTH = 1000;

    public ?string $reason;

    private function __construct(
        public DocumentId $id,
        public AccountId $accountId,
        public DocumentId $invoiceId,
        public int $revision,
        public DocumentNumber $number,
        public CalendarDate $issueDate,
        ?string $reason,
        public CorrectionOutcome $outcome,
    ) {
        if ($revision < 1) {
            throw new \LogicException('Correction revisions start at 1.');
        }

        if ($id->equals($invoiceId)) {
            throw new \LogicException('A correction must have its own id.');
        }

        $this->reason = $reason === null ? null : Text::required($reason, 'reason', self::REASON_MAX_LENGTH);
    }

    /**
     * @internal Corrections are issued only through Invoice::correct(), which guards the order of revisions.
     */
    public static function issue(
        DocumentId $id,
        AccountId $accountId,
        DocumentId $invoiceId,
        int $revision,
        DocumentNumber $number,
        CalendarDate $issueDate,
        ?string $reason,
        CorrectionOutcome $outcome,
    ): self {
        return new self($id, $accountId, $invoiceId, $revision, $number, $issueDate, $reason, $outcome);
    }

    /**
     * Rehydration. The differences are not stored: they are recomputed from the stored states
     * of revisions n-1 and n.
     */
    public static function fromPersistence(
        DocumentId $id,
        AccountId $accountId,
        DocumentId $invoiceId,
        int $revision,
        DocumentNumber $number,
        CalendarDate $issueDate,
        ?string $reason,
        DocumentState $before,
        DocumentState $after,
    ): self {
        return new self($id, $accountId, $invoiceId, $revision, $number, $issueDate, $reason, CorrectionOutcome::between($before, $after));
    }

    public function type(): CorrectionType
    {
        return $this->outcome->type;
    }

    /**
     * State of the invoice after this correction.
     */
    public function state(): DocumentState
    {
        return $this->outcome->after;
    }
}
