<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\V1\StoreInvoiceRequest;
use App\Http\Resources\Api\V1\DocumentResource;
use App\Invoicing\Application\Interfaces\DocumentReader;
use App\Invoicing\Application\UseCases\IssueInvoice;
use Illuminate\Http\JsonResponse;

final class InvoiceController
{
    /**
     * POST /api/v1/invoices
     */
    public function store(StoreInvoiceRequest $request, IssueInvoice $issueInvoice, DocumentReader $documents): JsonResponse
    {
        $invoiceId = $issueInvoice->handle($request->toInput());

        $invoice = $documents->find($request->accountId(), $invoiceId)
            ?? throw new \LogicException(sprintf('Issued invoice %s cannot be read back.', $invoiceId));

        return DocumentResource::make($invoice)->response()->setStatusCode(201);
    }
}
