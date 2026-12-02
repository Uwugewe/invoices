<?php

declare(strict_types=1);

namespace App\Invoicing\Domain\Correction\Enums;

enum LineChangeKind: string
{
    case Added = 'added';
    case Removed = 'removed';
    case Modified = 'modified';
}
