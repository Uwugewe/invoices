<?php

declare(strict_types=1);

namespace App\Invoicing\Infrastructure\Database;

use App\Invoicing\Application\Exceptions\IdempotencyKeyReused;
use App\Invoicing\Application\Interfaces\IdempotencyKeys;
use App\Invoicing\Domain\Document\ValueObjects\AccountId;
use App\Invoicing\Domain\Document\ValueObjects\DocumentId;
use Illuminate\Database\ConnectionInterface;

/**
 * Idempotency keys in `idempotency_keys`, written in the same transaction as the document.
 *
 * INSERT … ON CONFLICT DO NOTHING waits when another transaction is inserting the same key:
 * if it commits, nothing is inserted and we replay its result; if it rolls back, our insert
 * succeeds and the request is processed normally.
 */
final readonly class PostgresIdempotencyKeys implements IdempotencyKeys
{
    public function __construct(private ConnectionInterface $db) {}

    public function reserve(AccountId $accountId, string $key, string $requestHash): ?DocumentId
    {
        $inserted = $this->db->selectOne(
            'INSERT INTO idempotency_keys (account_id, key, request_hash)
             VALUES (?, ?, ?)
             ON CONFLICT (account_id, key) DO NOTHING
             RETURNING key',
            [$accountId->value, $key, $requestHash],
        );

        if ($inserted !== null) {
            return null;
        }

        $existing = $this->db->selectOne(
            'SELECT request_hash, document_id FROM idempotency_keys WHERE account_id = ? AND key = ?',
            [$accountId->value, $key],
        );

        if ($existing->request_hash !== $requestHash) {
            throw IdempotencyKeyReused::forKey($key);
        }

        if ($existing->document_id === null) {
            throw new \LogicException(sprintf('Idempotency key "%s" is committed without a document.', $key));
        }

        return DocumentId::of($existing->document_id);
    }

    public function complete(AccountId $accountId, string $key, DocumentId $documentId): void
    {
        $this->db->update(
            'UPDATE idempotency_keys SET document_id = ? WHERE account_id = ? AND key = ?',
            [$documentId->value, $accountId->value, $key],
        );
    }
}
