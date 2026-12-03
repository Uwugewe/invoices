<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Numbering counters: one row per account, document type and month. Incremented with
 * INSERT … ON CONFLICT DO UPDATE in the transaction that creates the document (docs/schema.md).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_number_sequences', function (Blueprint $table) {
            $table->uuid('account_id');
            $table->string('document_type', 16);
            $table->char('period', 7);
            $table->integer('last_number');

            $table->primary(['account_id', 'document_type', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_number_sequences');
    }
};
