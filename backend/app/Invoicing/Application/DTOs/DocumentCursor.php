<?php

declare(strict_types=1);

namespace App\Invoicing\Application\DTOs;

use App\Invoicing\Domain\Document\ValueObjects\CalendarDate;
use App\Invoicing\Domain\Document\ValueObjects\DocumentId;
use App\Invoicing\Domain\InvariantViolation;

/**
 * Position in the search results: the last document of the previous page. The next page starts
 * right after it in the order (issue_date DESC, id DESC).
 *
 * Sent to the client as an opaque string, so the format can change without changing the API.
 */
final readonly class DocumentCursor
{
    public function __construct(
        public CalendarDate $issueDate,
        public DocumentId $id,
    ) {}

    public static function fromString(string $cursor): self
    {
        $decoded = base64_decode(strtr($cursor, '-_', '+/'), true);
        $parts = $decoded === false ? [] : explode('|', $decoded);

        if (count($parts) !== 2) {
            throw InvariantViolation::invalidValue('cursor', 'Invalid cursor.');
        }

        return new self(CalendarDate::of($parts[0]), DocumentId::of($parts[1]));
    }

    public function toString(): string
    {
        return rtrim(strtr(base64_encode($this->issueDate->value.'|'.$this->id->value), '+/', '-_'), '=');
    }
}
