<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Invoicing\Application\Exceptions\DocumentNotFound;
use App\Invoicing\Domain\Document\ValueObjects\DocumentId;
use App\Invoicing\Domain\InvariantViolation;

/**
 * GET /api/v1/documents/{document_id}. No body or query parameters, only the id from the URL.
 */
final class ShowDocumentRequest extends ApiRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * A value that is not a valid document id cannot belong to any document, so it is reported
     * the same way as a missing document (404).
     */
    public function documentId(): DocumentId
    {
        $id = (string) $this->route('document_id');

        try {
            return DocumentId::of($id);
        } catch (InvariantViolation) {
            throw DocumentNotFound::withId($id);
        }
    }
}
