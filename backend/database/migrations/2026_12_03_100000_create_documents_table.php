<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Invoices and corrections. Every row is one revision with the full state of the parties
 * and totals (see docs/schema.md). Rows are only ever inserted, never updated.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->uuid('id');
            $table->uuid('account_id');
            $table->string('type', 16);
            $table->uuid('invoice_id');
            $table->integer('revision');
            $table->string('number', 64);
            $table->date('issue_date');
            $table->date('sale_date')->nullable();
            $table->char('currency', 3);
            $table->text('reason')->nullable();

            $table->string('seller_name', 255);
            $table->char('seller_nip', 10);
            $table->string('seller_street', 255);
            $table->string('seller_postal_code', 16);
            $table->string('seller_city', 100);
            $table->char('seller_country', 2);

            $table->string('buyer_name', 255);
            $table->char('buyer_nip', 10);
            $table->string('buyer_street', 255);
            $table->string('buyer_postal_code', 16);
            $table->string('buyer_city', 100);
            $table->char('buyer_country', 2);

            $table->decimal('total_net', 18, 2);
            $table->decimal('total_vat', 18, 2);
            $table->decimal('total_gross', 18, 2);
            $table->integer('next_position');
            $table->timestampTz('created_at', 6)->useCurrent();

            // Explicit primary key before the self-referencing foreign key: a fluent ->primary()
            // on the column would be added after all explicit commands, i.e. after the foreign key.
            $table->primary('id');

            // An invoice points to itself; a correction points to its invoice.
            $table->foreign('invoice_id')->references('id')->on('documents');
            $table->unique(['invoice_id', 'revision']);
            $table->unique(['account_id', 'type', 'number']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE documents
                ADD CONSTRAINT documents_type_check
                    CHECK (type IN ('invoice', 'correction')),
                ADD CONSTRAINT documents_revision_chain_check CHECK (
                    (type = 'invoice'    AND revision = 0 AND invoice_id = id  AND sale_date IS NOT NULL AND reason IS NULL)
                    OR
                    (type = 'correction' AND revision > 0 AND invoice_id <> id AND sale_date IS NULL)
                ),
                ADD CONSTRAINT documents_totals_check
                    CHECK (total_gross = total_net + total_vat),
                ADD CONSTRAINT documents_next_position_check
                    CHECK (next_position > 0)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};
