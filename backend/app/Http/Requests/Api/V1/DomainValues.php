<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Invoicing\Domain\InvariantViolation;
use Illuminate\Validation\ValidationException;

/**
 * Builds domain values from request input and collects domain errors under request paths
 * (e.g. "lines.0.quantity"). The domain stays the only place where business rules live;
 * form request rules only check the shape of the JSON.
 */
final class DomainValues
{
    /** @var array<string, list<string>> */
    private array $errors = [];

    /**
     * @template T
     *
     * @param  callable(): T  $make
     * @return T|null
     */
    public function attempt(string $path, callable $make): mixed
    {
        try {
            return $make();
        } catch (InvariantViolation $e) {
            $this->errors[$path][] = $e->getMessage();

            return null;
        }
    }

    /**
     * @throws ValidationException
     */
    public function throwIfInvalid(): void
    {
        if ($this->errors !== []) {
            throw ValidationException::withMessages($this->errors);
        }
    }
}
