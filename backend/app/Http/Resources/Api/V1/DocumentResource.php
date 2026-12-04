<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Invoicing\Application\DTOs\DocumentView;
use App\Invoicing\Domain\Correction\ValueObjects\CorrectionOutcome;
use App\Invoicing\Domain\Correction\ValueObjects\LineDifference;
use App\Invoicing\Domain\Document\Enums\VatRate;
use App\Invoicing\Domain\Document\ValueObjects\DocumentTotals;
use App\Invoicing\Domain\Document\ValueObjects\LineItem;
use App\Invoicing\Domain\Document\ValueObjects\NetVatGross;
use App\Invoicing\Domain\Document\ValueObjects\Party;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A stored document in API responses. Amounts and quantities are strings, never floats.
 *
 * Both document types show the full state of their revision (for a correction: the state after it).
 * A correction also shows the corrected invoice, its type and the differences against the
 * previous revision.
 */
final class DocumentResource extends JsonResource
{
    public function __construct(private readonly DocumentView $document)
    {
        parent::__construct($document);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $document = $this->document;
        $state = $document->state;
        $correction = $document->correction;

        return [
            'id' => $document->id->value,
            'type' => $document->type->value,
            'number' => $document->number->value,
            'revision' => $document->revision,
            'issue_date' => $document->issueDate->value,
            'sale_date' => $document->saleDate?->value,
            $this->mergeWhen($correction !== null, fn (): array => [
                'reason' => $document->reason,
                'invoice' => [
                    'id' => $document->invoiceId->value,
                    'number' => $document->invoiceNumber?->value,
                ],
                'correction_type' => $correction?->type->value,
            ]),
            'currency' => $state->currency->code,
            'seller' => self::party($state->seller),
            'buyer' => self::party($state->buyer),
            'lines' => array_values(array_map(self::line(...), $state->lines)),
            'totals' => self::totals($state->totals),
            $this->mergeWhen($correction !== null, fn (): array => [
                'differences' => $correction === null ? null : self::differences($correction),
            ]),
        ];
    }

    /**
     * Differences against the previous revision: changed lines (before, after, after - before),
     * totals per VAT rate and the buyer, when changed.
     *
     * @return array<string, mixed>
     */
    private static function differences(CorrectionOutcome $correction): array
    {
        return [
            'lines' => array_map(static fn (LineDifference $line): array => [
                'position' => $line->position,
                'change' => $line->kind->value,
                'before' => $line->before === null ? null : self::line($line->before),
                'after' => $line->after === null ? null : self::line($line->after),
                'difference' => self::amounts($line->difference),
            ], $correction->lineDifferences),
            'totals' => self::totals($correction->difference),
            'buyer' => $correction->buyerChanged()
                ? ['before' => self::party($correction->before->buyer), 'after' => self::party($correction->after->buyer)]
                : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function party(Party $party): array
    {
        return [
            'name' => $party->name,
            'nip' => $party->nip->value,
            'address' => [
                'street' => $party->address->street,
                'postal_code' => $party->address->postalCode,
                'city' => $party->address->city,
                'country_code' => $party->address->countryCode,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function line(LineItem $line): array
    {
        return [
            'position' => $line->position,
            'name' => $line->name,
            'quantity' => $line->quantity->toString(),
            'unit_net_price' => $line->unitNetPrice->toString(),
            'vat_rate' => $line->vatRate->value,
            ...self::amounts($line->amounts),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function totals(DocumentTotals $totals): array
    {
        return [
            ...self::amounts($totals->total),
            'by_vat_rate' => array_map(
                static fn (VatRate $rate): array => ['vat_rate' => $rate->value, ...self::amounts($totals->forRate($rate))],
                $totals->rates(),
            ),
        ];
    }

    /**
     * @return array{net: string, vat: string, gross: string}
     */
    private static function amounts(NetVatGross $amounts): array
    {
        return [
            'net' => $amounts->net->toString(),
            'vat' => $amounts->vat->toString(),
            'gross' => $amounts->gross->toString(),
        ];
    }
}
