<?php

use App\Http\Controllers\Api\V1\CorrectionController;
use App\Http\Controllers\Api\V1\DocumentController;
use App\Http\Controllers\Api\V1\InvoiceController;
use App\Http\Middleware\RequireIdempotencyKey;
use App\Http\Middleware\ResolveAccountId;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware(ResolveAccountId::class)->group(function (): void {
    // Requests that issue documents: retried requests must not create duplicates.
    Route::middleware(RequireIdempotencyKey::class)->group(function (): void {
        Route::post('invoices', [InvoiceController::class, 'store']);
        Route::post('invoices/{invoice_id}/corrections', [CorrectionController::class, 'store']);
    });

    Route::get('documents', [DocumentController::class, 'index']);
    Route::get('documents/{document_id}', [DocumentController::class, 'show']);
});
