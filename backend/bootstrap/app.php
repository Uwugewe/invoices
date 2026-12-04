<?php

use App\Invoicing\Application\Exceptions\DocumentNotFound;
use App\Invoicing\Application\Exceptions\IdempotencyKeyReused;
use App\Invoicing\Domain\InvariantViolation;
use App\Invoicing\Domain\Invoice\Exceptions\InvoiceNotFound;
use App\Invoicing\Domain\Invoice\Exceptions\RevisionConflict;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Domain and application errors → HTTP (docs/architecture.md, section 5).
        $exceptions->render(fn (InvariantViolation $e) => response()->json(array_filter([
            'message' => $e->getMessage(),
            'code' => $e->errorCode,
            'field' => $e->field,
        ], static fn ($value) => $value !== null), 422));

        $exceptions->render(fn (IdempotencyKeyReused $e) => response()->json([
            'message' => $e->getMessage(),
            'code' => 'idempotency_key_reused',
        ], 422));

        $exceptions->render(fn (RevisionConflict $e) => response()->json([
            'message' => $e->getMessage(),
            'code' => 'revision_conflict',
            'expected_revision' => $e->expectedRevision,
            'current_revision' => $e->currentRevision,
        ], 409));

        $exceptions->render(fn (InvoiceNotFound $e) => response()->json([
            'message' => $e->getMessage(),
            'code' => 'invoice_not_found',
        ], 404));

        $exceptions->render(fn (DocumentNotFound $e) => response()->json([
            'message' => $e->getMessage(),
            'code' => 'document_not_found',
        ], 404));

        // PostgreSQL 55P03 (lock_not_available): a row lock was not granted within lock_timeout,
        // e.g. another correction of the same invoice hangs. A temporary condition, not the
        // client's fault: the same request with the same Idempotency-Key can be retried safely.
        // 409 stays reserved for "your data is outdated" (revision_conflict).
        $exceptions->render(fn (QueryException $e) => $e->getCode() === '55P03'
            ? response()->json([
                'message' => 'The document is being changed by another request. Retry the same request later.',
                'code' => 'lock_timeout',
            ], 503, ['Retry-After' => '5'])
            : null);
    })->create();
