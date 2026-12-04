<?php

declare(strict_types=1);

namespace App\Invoicing\Application\DTOs;

/**
 * One page of search results. `next` is null on the last page.
 */
final readonly class DocumentPage
{
    /**
     * @param  list<DocumentSummary>  $documents
     */
    public function __construct(
        public array $documents,
        public ?DocumentCursor $next,
    ) {}
}
