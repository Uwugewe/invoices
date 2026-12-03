<?php

declare(strict_types=1);

namespace App\Invoicing\Infrastructure\Database;

use App\Invoicing\Domain\Document\Enums\DocumentType;
use App\Invoicing\Domain\Document\Interfaces\DocumentNumbers;
use App\Invoicing\Domain\Document\ValueObjects\AccountId;
use App\Invoicing\Domain\Document\ValueObjects\CalendarDate;
use App\Invoicing\Domain\Document\ValueObjects\DocumentNumber;
use Illuminate\Database\ConnectionInterface;

/**
 * Numbering counter in `document_number_sequences`. One statement reads, increments and locks
 * the counter row until the end of the transaction: concurrent documents of the same series
 * get consecutive numbers, and a rollback also rolls back the counter (no gaps).
 */
final readonly class PostgresDocumentNumbers implements DocumentNumbers
{
    public function __construct(private ConnectionInterface $db) {}

    public function next(AccountId $accountId, DocumentType $type, CalendarDate $issueDate): DocumentNumber
    {
        $row = $this->db->selectOne(
            'INSERT INTO document_number_sequences (account_id, document_type, period, last_number)
             VALUES (?, ?, ?, 1)
             ON CONFLICT (account_id, document_type, period)
             DO UPDATE SET last_number = document_number_sequences.last_number + 1
             RETURNING last_number',
            [$accountId->value, $type->value, $issueDate->period()],
        );

        return DocumentNumber::inSeries($type, $issueDate, (int) $row->last_number);
    }
}
