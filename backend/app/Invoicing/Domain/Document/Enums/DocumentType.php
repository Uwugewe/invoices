<?php

declare(strict_types=1);

namespace App\Invoicing\Domain\Document\Enums;

enum DocumentType: string
{
    case Invoice = 'invoice';
    case Correction = 'correction';

    /**
     * Prefix of the numbering series: FV/2026/12/000124, KOR/2026/12/000045.
     */
    public function seriesPrefix(): string
    {
        return match ($this) {
            self::Invoice => 'FV',
            self::Correction => 'KOR',
        };
    }
}
