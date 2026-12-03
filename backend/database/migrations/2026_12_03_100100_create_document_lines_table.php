<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lines of every revision: all lines of the document in that revision, not only the changed ones.
 * Amounts are stored, so correction differences are computed from stored values (docs/schema.md).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_lines', function (Blueprint $table) {
            $table->uuid('document_id');
            $table->integer('position');
            $table->string('name', 512);
            $table->decimal('quantity', 13, 4);
            $table->decimal('unit_net_price', 11, 2);
            $table->string('vat_rate', 2);
            $table->decimal('net', 14, 2);
            $table->decimal('vat', 14, 2);
            $table->decimal('gross', 14, 2);

            $table->primary(['document_id', 'position']);
            $table->foreign('document_id')->references('id')->on('documents');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE document_lines
                ADD CONSTRAINT document_lines_position_check
                    CHECK (position > 0),
                ADD CONSTRAINT document_lines_quantity_check
                    CHECK (quantity > 0),
                ADD CONSTRAINT document_lines_unit_net_price_check
                    CHECK (unit_net_price >= 0),
                ADD CONSTRAINT document_lines_vat_rate_check
                    CHECK (vat_rate IN ('23', '8', '5', '0', 'zw', 'np')),
                ADD CONSTRAINT document_lines_amounts_check
                    CHECK (gross = net + vat)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('document_lines');
    }
};
