<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Invoicing\Application\DTOs\DocumentSummary;
use App\Invoicing\Domain\Document\Enums\DocumentType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A document in search results: header, buyer and totals, without lines.
 */
final class DocumentSummaryResource extends JsonResource
{
    public function __construct(private readonly DocumentSummary $document)
    {
        parent::__construct($document);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $document = $this->document;

        return [
            'id' => $document->id->value,
            'type' => $document->type->value,
            'number' => $document->number->value,
            'revision' => $document->revision,
            $this->mergeWhen($document->type === DocumentType::Correction, fn (): array => [
                'invoice' => [
                    'id' => $document->invoiceId->value,
                    'number' => $document->invoiceNumber->value,
                ],
            ]),
            'issue_date' => $document->issueDate->value,
            'currency' => $document->currency->code,
            'buyer' => [
                'name' => $document->buyerName,
                'nip' => $document->buyerNip->value,
            ],
            'totals' => [
                'net' => $document->totals->net->toString(),
                'vat' => $document->totals->vat->toString(),
                'gross' => $document->totals->gross->toString(),
            ],
        ];
    }
}
