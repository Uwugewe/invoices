<?php

declare(strict_types=1);

namespace App\Invoicing\Domain\Correction\Contracts;

/**
 * One line operation within a correction: AddLine, UpdateLine or RemoveLine.
 */
interface LineChange {}
