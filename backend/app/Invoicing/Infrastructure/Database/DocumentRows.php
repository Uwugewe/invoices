<?php

declare(strict_types=1);

namespace App\Invoicing\Infrastructure\Database;

use App\Invoicing\Domain\Document\Enums\VatRate;
use App\Invoicing\Domain\Document\ValueObjects\Address;
use App\Invoicing\Domain\Document\ValueObjects\Amount;
use App\Invoicing\Domain\Document\ValueObjects\Currency;
use App\Invoicing\Domain\Document\ValueObjects\DocumentId;
use App\Invoicing\Domain\Document\ValueObjects\DocumentState;
use App\Invoicing\Domain\Document\ValueObjects\LineItem;
use App\Invoicing\Domain\Document\ValueObjects\NetVatGross;
use App\Invoicing\Domain\Document\ValueObjects\Nip;
use App\Invoicing\Domain\Document\ValueObjects\Party;
use App\Invoicing\Domain\Document\ValueObjects\Quantity;
use App\Invoicing\Domain\Document\ValueObjects\UnitNetPrice;

/**
 * Maps a DocumentState to rows of `documents` / `document_lines` and back.
 */
final class DocumentRows
{
    /**
     * Columns of `documents` that describe the state of a revision, including the search copy of line names.
     *
     * @return array<string, string|int>
     */
    public function stateColumns(DocumentState $state): array
    {
        return [
            'currency' => $state->currency->code,
            ...$this->partyColumns('seller', $state->seller),
            ...$this->partyColumns('buyer', $state->buyer),
            'total_net' => $state->totals->total->net->toString(),
            'total_vat' => $state->totals->total->vat->toString(),
            'total_gross' => $state->totals->total->gross->toString(),
            'next_position' => $state->nextPosition,
            'line_names' => $this->lineNames($state),
        ];
    }

    /**
     * Search copy of the line names (docs/architecture.md, section 6), separated by a newline.
     * Names never contain a newline (Text normalises whitespace to single spaces), so a search
     * fragment never matches across two names.
     */
    private function lineNames(DocumentState $state): string
    {
        return implode("\n", array_map(static fn (LineItem $line): string => $line->name, array_values($state->lines)));
    }

    /**
     * @return list<array<string, string|int>>
     */
    public function lineRows(DocumentId $documentId, DocumentState $state): array
    {
        $rows = [];

        foreach ($state->lines as $line) {
            $rows[] = [
                'document_id' => $documentId->value,
                'position' => $line->position,
                'name' => $line->name,
                'quantity' => $line->quantity->toDecimal()->toString(),
                'unit_net_price' => $line->unitNetPrice->toString(),
                'vat_rate' => $line->vatRate->value,
                'net' => $line->amounts->net->toString(),
                'vat' => $line->amounts->vat->toString(),
                'gross' => $line->amounts->gross->toString(),
            ];
        }

        return $rows;
    }

    /**
     * Rebuilds the state of a revision from its `documents` row and its `document_lines` rows.
     *
     * @param  list<object>  $lineRows
     */
    public function state(object $document, array $lineRows): DocumentState
    {
        return DocumentState::fromPersistence(
            $this->party($document, 'seller'),
            $this->party($document, 'buyer'),
            Currency::of($document->currency),
            array_map($this->line(...), $lineRows),
            (int) $document->next_position,
        );
    }

    /**
     * Amounts are stored and must match what the domain computes. A difference means the
     * calculation rules changed after the document was issued: fail loudly instead of
     * silently showing different numbers than on the issued document.
     */
    private function line(object $row): LineItem
    {
        $line = LineItem::fromPersistence(
            (int) $row->position,
            $row->name,
            Quantity::of($row->quantity),
            UnitNetPrice::of($row->unit_net_price),
            VatRate::from($row->vat_rate),
        );

        $stored = NetVatGross::of(Amount::of($row->net), Amount::of($row->vat));

        if (! $line->amounts->equals($stored) || ! $line->amounts->gross->equals(Amount::of($row->gross))) {
            throw new \UnexpectedValueException(sprintf(
                'Stored amounts of line %d in document %s differ from the amounts computed by the current rules.',
                $row->position,
                $row->document_id,
            ));
        }

        return $line;
    }

    /**
     * @return array<string, string>
     */
    private function partyColumns(string $prefix, Party $party): array
    {
        return [
            "{$prefix}_name" => $party->name,
            "{$prefix}_nip" => $party->nip->value,
            "{$prefix}_street" => $party->address->street,
            "{$prefix}_postal_code" => $party->address->postalCode,
            "{$prefix}_city" => $party->address->city,
            "{$prefix}_country" => $party->address->countryCode,
        ];
    }

    private function party(object $row, string $prefix): Party
    {
        return Party::of(
            $row->{"{$prefix}_name"},
            Nip::of($row->{"{$prefix}_nip"}),
            Address::of(
                $row->{"{$prefix}_street"},
                $row->{"{$prefix}_postal_code"},
                $row->{"{$prefix}_city"},
                $row->{"{$prefix}_country"},
            ),
        );
    }
}
