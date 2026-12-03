<?php

declare(strict_types=1);

namespace App\Invoicing\Application\Interfaces;

use App\Invoicing\Application\Exceptions\IdempotencyKeyReused;
use App\Invoicing\Domain\Document\ValueObjects\AccountId;
use App\Invoicing\Domain\Document\ValueObjects\DocumentId;

/**
 * Idempotency keys of requests that create documents. Must work inside the transaction that
 * creates the document, so the key and the document are stored together or not at all.
 */
interface IdempotencyKeys
{
    /**
     * Reserves the key for the current transaction.
     *
     * Returns null when the key is new. Returns the id of the document created by the earlier
     * request when the same key comes again with the same request. If another transaction is
     * processing the same key right now, waits until it finishes.
     *
     * @throws IdempotencyKeyReused when the key was used for a different request
     */
    public function reserve(AccountId $accountId, string $key, string $requestHash): ?DocumentId;

    /**
     * Links the reserved key to the document created in the current transaction.
     */
    public function complete(AccountId $accountId, string $key, DocumentId $documentId): void;
}
