<?php

declare(strict_types=1);

namespace App\Invoicing\Infrastructure;

use App\Invoicing\Application\Interfaces\DocumentReader;
use App\Invoicing\Application\Interfaces\IdempotencyKeys;
use App\Invoicing\Domain\Document\Interfaces\DocumentNumbers;
use App\Invoicing\Domain\Invoice\Interfaces\InvoiceRepository;
use App\Invoicing\Infrastructure\Database\PostgresDocumentNumbers;
use App\Invoicing\Infrastructure\Database\PostgresDocumentReader;
use App\Invoicing\Infrastructure\Database\PostgresIdempotencyKeys;
use App\Invoicing\Infrastructure\Database\PostgresInvoiceRepository;
use Illuminate\Support\ServiceProvider;

/**
 * Binds domain and application interfaces to their PostgreSQL implementations.
 */
final class InvoicingServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $bindings = [
        InvoiceRepository::class => PostgresInvoiceRepository::class,
        DocumentNumbers::class => PostgresDocumentNumbers::class,
        IdempotencyKeys::class => PostgresIdempotencyKeys::class,
        DocumentReader::class => PostgresDocumentReader::class,
    ];
}
