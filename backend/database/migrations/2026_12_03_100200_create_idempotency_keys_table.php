<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Idempotency keys of requests that create documents. Written in the same transaction
 * as the document; rows older than 48 hours are removed by a scheduled command.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->uuid('account_id');
            $table->string('key', 255);
            $table->char('request_hash', 64);
            $table->uuid('document_id')->nullable();
            $table->timestampTz('created_at', 6)->useCurrent();

            $table->primary(['account_id', 'key']);
            $table->foreign('document_id')->references('id')->on('documents');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_keys');
    }
};
