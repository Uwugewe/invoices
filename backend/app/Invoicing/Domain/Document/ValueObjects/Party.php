<?php

declare(strict_types=1);

namespace App\Invoicing\Domain\Document\ValueObjects;

use App\Invoicing\Domain\Shared\Text;

/**
 * Seller or buyer data as printed on the document (a snapshot, not a reference to a contractor record).
 */
final readonly class Party
{
    public const int NAME_MAX_LENGTH = 255;

    private function __construct(
        public string $name,
        public Nip $nip,
        public Address $address,
    ) {}

    public static function of(string $name, Nip $nip, Address $address): self
    {
        return new self(Text::required($name, 'name', self::NAME_MAX_LENGTH), $nip, $address);
    }

    public function withName(string $name): self
    {
        return self::of($name, $this->nip, $this->address);
    }

    public function withAddress(Address $address): self
    {
        return new self($this->name, $this->nip, $address);
    }

    public function equals(self $other): bool
    {
        return $this->name === $other->name
            && $this->nip->equals($other->nip)
            && $this->address->equals($other->address);
    }
}
