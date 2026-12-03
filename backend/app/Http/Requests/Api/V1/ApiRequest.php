<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Http\Middleware\RequireIdempotencyKey;
use App\Invoicing\Domain\Document\ValueObjects\AccountId;
use App\Invoicing\Domain\Document\ValueObjects\Address;
use App\Invoicing\Domain\Document\ValueObjects\Party;
use App\Invoicing\Domain\Shared\Text;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Common parts of API requests: values set by middleware and party (seller/buyer) input.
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
     * @return array<string, list<string>>
     */
    protected static function addressRules(string $path): array
    {
        return [
            $path => ['required', 'array'],
            "{$path}.street" => ['required', 'string'],
            "{$path}.postal_code" => ['required', 'string'],
            "{$path}.city" => ['required', 'string'],
            "{$path}.country_code" => ['required', 'string'],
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
}
