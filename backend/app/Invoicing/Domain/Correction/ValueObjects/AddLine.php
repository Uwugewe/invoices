<?php

declare(strict_types=1);

namespace App\Invoicing\Domain\Correction\ValueObjects;

use App\Invoicing\Domain\Correction\Interfaces\LineChange;
use App\Invoicing\Domain\Document\ValueObjects\NewLine;

final readonly class AddLine implements LineChange
{
    public function __construct(public NewLine $line) {}
}
