<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Http\Middleware\RequireIdempotencyKey;
use App\Invoicing\Domain\Document\Enums\VatRate;
use App\Invoicing\Domain\Document\ValueObjects\AccountId;
use App\Invoicing\Domain\Document\ValueObjects\Address;
use App\Invoicing\Domain\Document\ValueObjects\LineItem;
use App\Invoicing\Domain\Document\ValueObjects\NewLine;
use App\Invoicing\Domain\Document\ValueObjects\Party;
use App\Invoicing\Domain\Document\ValueObjects\Quantity;
use App\Invoicing\Domain\Document\ValueObjects\UnitNetPrice;
use App\Invoicing\Domain\Shared\Text;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Common parts of API requests: values set by middleware, party (seller/buyer) input and new lines.
 */
abstract class ApiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function accountId(): AccountId
    {
        return $this->attributes->get(AccountId::class);
    }

    public function idempotencyKey(): string
    {
        return $this->attributes->get(RequireIdempotencyKey::KEY);
    }

    public function requestHash(): string
    {
        return $this->attributes->get(RequireIdempotencyKey::REQUEST_HASH);
    }

    /**
     * An optional address (the buyer's address in a correction) is either absent or complete.
     *
     * @return array<string, list<string>>
     */
    protected static function addressRules(string $path, bool $required = true): array
    {
        $part = $required ? 'required' : "required_with:{$path}";

        return [
            $path => [$required ? 'required' : 'sometimes', 'array'],
            "{$path}.street" => [$part, 'string'],
            "{$path}.postal_code" => [$part, 'string'],
            "{$path}.city" => [$part, 'string'],
            "{$path}.country_code" => [$part, 'string'],
        ];
    }

    protected function address(DomainValues $values, string $path): ?Address
    {
        $address = (array) $this->input($path);

        return $values->attempt($path, fn () => Address::of(
            (string) $address['street'],
            (string) $address['postal_code'],
            (string) $address['city'],
            (string) $address['country_code'],
        ));
    }

    protected function name(DomainValues $values, string $path): ?string
    {
        return $values->attempt($path, fn () => Text::required((string) $this->input($path), 'name', Party::NAME_MAX_LENGTH));
    }

    /**
     * A new line: a line of an issued invoice or a line added by a correction.
     *
     * @param  array<string, mixed>  $line
     */
    protected function newLine(DomainValues $values, string $path, array $line): ?NewLine
    {
        $name = $values->attempt("{$path}.name", fn () => Text::required((string) $line['name'], 'name', LineItem::NAME_MAX_LENGTH));
        $quantity = $values->attempt("{$path}.quantity", fn () => Quantity::of((string) $line['quantity']));
        $price = $values->attempt("{$path}.unit_net_price", fn () => UnitNetPrice::of((string) $line['unit_net_price']));

        return $name !== null && $quantity !== null && $price !== null
            ? new NewLine($name, $quantity, $price, VatRate::from((string) $line['vat_rate']))
            : null;
    }
}
