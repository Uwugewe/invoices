<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\V1\SearchDocumentsRequest;
use App\Http\Requests\Api\V1\ShowDocumentRequest;
use App\Http\Resources\Api\V1\DocumentResource;
use App\Http\Resources\Api\V1\DocumentSummaryResource;
use App\Invoicing\Application\Exceptions\DocumentNotFound;
use App\Invoicing\Application\Interfaces\DocumentReader;
use Illuminate\Http\JsonResponse;

final class DocumentController
{
    /**
     * GET /api/v1/documents: search invoices and corrections. Reading only, so it goes straight
     * to the read side, without a use case or the aggregate.
     */
    public function index(SearchDocumentsRequest $request, DocumentReader $documents): JsonResponse
    {
        $page = $documents->search($request->accountId(), $request->filters(), $request->cursor(), $request->limit());

        return DocumentSummaryResource::collection($page->documents)
            ->additional(['meta' => ['next_cursor' => $page->next?->toString()]])
            ->response();
    }

    /**
     * GET /api/v1/documents/{document_id}: one invoice or correction in the state of its own
     * revision. For a correction also the differences from the previous revision, as in the
     * response of POST.
     */
    public function show(ShowDocumentRequest $request, DocumentReader $documents): JsonResponse
    {
        $id = $request->documentId();

        $document = $documents->find($request->accountId(), $id) ?? throw DocumentNotFound::withId($id);

        return DocumentResource::make($document)->response();
    }
}
