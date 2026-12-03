<?php

use App\Invoicing\Application\Exceptions\IdempotencyKeyReused;
use App\Invoicing\Domain\InvariantViolation;
use App\Invoicing\Domain\Invoice\Exceptions\InvoiceNotFound;
use App\Invoicing\Domain\Invoice\Exceptions\RevisionConflict;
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
    })->create();
