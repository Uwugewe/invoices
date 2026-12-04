<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\V1\StoreCorrectionRequest;
use App\Http\Resources\Api\V1\DocumentResource;
use App\Invoicing\Application\Interfaces\DocumentReader;
use App\Invoicing\Application\UseCases\IssueCorrection;
use Illuminate\Http\JsonResponse;

final class CorrectionController
{
    /**
     * POST /api/v1/invoices/{invoice_id}/corrections
     */
    public function store(StoreCorrectionRequest $request, IssueCorrection $issueCorrection, DocumentReader $documents): JsonResponse
    {
        $correctionId = $issueCorrection->handle($request->toInput());

        $correction = $documents->find($request->accountId(), $correctionId)
            ?? throw new \LogicException(sprintf('Issued correction %s cannot be read back.', $correctionId));

        return DocumentResource::make($correction)->response()->setStatusCode(201);
    }
}
