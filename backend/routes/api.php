<?php

use App\Http\Controllers\Api\V1\InvoiceController;
use App\Http\Middleware\RequireIdempotencyKey;
use App\Http\Middleware\ResolveAccountId;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware(ResolveAccountId::class)->group(function (): void {
    Route::post('invoices', [InvoiceController::class, 'store'])->middleware(RequireIdempotencyKey::class);
});
