<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Invoicing\Application\DTOs\IssueInvoiceInput;
use App\Invoicing\Domain\Document\Enums\VatRate;
use App\Invoicing\Domain\Document\ValueObjects\CalendarDate;
use App\Invoicing\Domain\Document\ValueObjects\Currency;
use App\Invoicing\Domain\Document\ValueObjects\LineItem;
use App\Invoicing\Domain\Document\ValueObjects\NewLine;
use App\Invoicing\Domain\Document\ValueObjects\Nip;
use App\Invoicing\Domain\Document\ValueObjects\Party;
use App\Invoicing\Domain\Document\ValueObjects\Quantity;
use App\Invoicing\Domain\Document\ValueObjects\UnitNetPrice;
use App\Invoicing\Domain\Shared\Text;
use Illuminate\Validation\Rule;

/**
 * POST /api/v1/invoices. Rules check the shape of the JSON (amounts and quantities must be
 * strings); business rules are checked by the domain in toInput().
 */
final class StoreInvoiceRequest extends ApiRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'issue_date' => ['required', 'string'],
            'sale_date' => ['required', 'string'],
            'currency' => ['required', 'string'],
            ...self::partyRules('seller'),
            ...self::partyRules('buyer'),
            'lines' => ['required', 'array', 'list'],
            'lines.*' => ['required', 'array'],
            'lines.*.name' => ['required', 'string'],
            'lines.*.quantity' => ['required', 'string'],
            'lines.*.unit_net_price' => ['required', 'string'],
            'lines.*.vat_rate' => ['required', 'string', Rule::enum(VatRate::class)],
        ];
    }

    public function toInput(): IssueInvoiceInput
    {
        $values = new DomainValues;

        $issueDate = $values->attempt('issue_date', fn () => CalendarDate::of((string) $this->input('issue_date')));
        $saleDate = $values->attempt('sale_date', fn () => CalendarDate::of((string) $this->input('sale_date')));
        $currency = $values->attempt('currency', fn () => Currency::of((string) $this->input('currency')));
        $seller = $this->party($values, 'seller');
        $buyer = $this->party($values, 'buyer');
        $lines = $this->lines($values);

        $values->throwIfInvalid();

        return new IssueInvoiceInput(
            $this->accountId(),
            $this->idempotencyKey(),
            $this->requestHash(),
            $issueDate,
            $saleDate,
            $seller,
            $buyer,
            $currency,
            $lines,
        );
    }

    /**
     * @return array<string, list<string>>
     */
    private static function partyRules(string $path): array
    {
        return [
            $path => ['required', 'array'],
            "{$path}.name" => ['required', 'string'],
            "{$path}.nip" => ['required', 'string'],
            ...self::addressRules("{$path}.address"),
        ];
    }

    private function party(DomainValues $values, string $path): ?Party
    {
        $name = $this->name($values, "{$path}.name");
        $nip = $values->attempt("{$path}.nip", fn () => Nip::of((string) $this->input("{$path}.nip")));
        $address = $this->address($values, "{$path}.address");

        return $name !== null && $nip !== null && $address !== null ? Party::of($name, $nip, $address) : null;
    }

    /**
     * @return list<NewLine>
     */
    private function lines(DomainValues $values): array
    {
        $lines = [];

        foreach ((array) $this->input('lines') as $i => $line) {
            $name = $values->attempt("lines.{$i}.name", fn () => Text::required((string) $line['name'], 'name', LineItem::NAME_MAX_LENGTH));
            $quantity = $values->attempt("lines.{$i}.quantity", fn () => Quantity::of((string) $line['quantity']));
            $price = $values->attempt("lines.{$i}.unit_net_price", fn () => UnitNetPrice::of((string) $line['unit_net_price']));

            if ($name !== null && $quantity !== null && $price !== null) {
                $lines[] = new NewLine($name, $quantity, $price, VatRate::from((string) $line['vat_rate']));
            }
        }

        return $lines;
    }
}
