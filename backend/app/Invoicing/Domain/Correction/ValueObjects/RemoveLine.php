<?php

declare(strict_types=1);

namespace App\Invoicing\Domain\Correction\ValueObjects;

use App\Invoicing\Domain\Correction\Interfaces\LineChange;

final readonly class RemoveLine implements LineChange
{
    public function __construct(public int $position) {}
}
