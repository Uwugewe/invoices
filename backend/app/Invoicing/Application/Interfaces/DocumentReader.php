<?php

declare(strict_types=1);

namespace App\Invoicing\Application\Interfaces;

use App\Invoicing\Application\DTOs\DocumentCursor;
use App\Invoicing\Application\DTOs\DocumentFilters;
use App\Invoicing\Application\DTOs\DocumentPage;
use App\Invoicing\Application\DTOs\DocumentView;
use App\Invoicing\Domain\Document\ValueObjects\AccountId;
use App\Invoicing\Domain\Document\ValueObjects\DocumentId;

/**
 * Read side: stored documents for API responses. Returns plain data, not aggregates,
 * and takes no locks, because nothing read here is going to be changed.
 */
interface DocumentReader
{
    /**
     * A stored document (one revision), or null when it does not exist or belongs to another account.
     */
    public function find(AccountId $accountId, DocumentId $id): ?DocumentView;

    /**
     * Documents of the account matching all given filters, newest first (issue_date DESC, id DESC).
     * Pass the `next` cursor of a page to get the page after it.
     */
    public function search(AccountId $accountId, DocumentFilters $filters, ?DocumentCursor $after, int $limit): DocumentPage;
}
