<?php

declare(strict_types=1);

namespace App\Invoicing\Domain\Document\ValueObjects;

use App\Invoicing\Domain\InvariantViolation;
use App\Invoicing\Domain\Shared\Text;

final readonly class Address
{
    private function __construct(
        public string $street,
        public string $postalCode,
        public string $city,
        public string $countryCode,
    ) {}

    public static function of(string $street, string $postalCode, string $city, string $countryCode = 'PL'): self
    {
        $countryCode = strtoupper(trim($countryCode));

        if (preg_match('/^[A-Z]{2}$/', $countryCode) !== 1) {
            throw InvariantViolation::invalidValue('address.country_code', 'Country code must be a 2-letter ISO 3166-1 code.');
        }

        $postalCode = Text::required($postalCode, 'address.postal_code', 16);

        if ($countryCode === 'PL' && preg_match('/^\d{2}-\d{3}$/', $postalCode) !== 1) {
            throw InvariantViolation::invalidValue('address.postal_code', 'Polish postal code must have the format 00-000.');
        }

        return new self(
            Text::required($street, 'address.street', 255),
            $postalCode,
            Text::required($city, 'address.city', 100),
            $countryCode,
        );
    }

    public function equals(self $other): bool
    {
        return $this->street === $other->street
            && $this->postalCode === $other->postalCode
            && $this->city === $other->city
            && $this->countryCode === $other->countryCode;
    }
}
