<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Document search (docs/architecture.md, section 6).
 *
 * In production the indexes would be created with CREATE INDEX CONCURRENTLY, which cannot run
 * inside the transaction Laravel wraps PostgreSQL migrations in.
 */
return new class extends Migration
{
    public function up(): void
    {
        // pg_trgm: trigram index for ILIKE '%fragment%'.
        // btree_gin: lets a GIN index also hold account_id, so text search stays within one account.
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gin');

        // Names of the document's lines, separated by a newline. Written when the document is issued;
        // documents never change, so this copy cannot get out of sync with document_lines.
        Schema::table('documents', function (Blueprint $table): void {
            $table->text('line_names')->default('');
        });

        DB::statement(<<<'SQL'
            UPDATE documents d
            SET line_names = COALESCE(
                (SELECT string_agg(l.name, E'\n' ORDER BY l.position) FROM document_lines l WHERE l.document_id = d.id),
                ''
            )
            SQL);

        // The default only filled existing rows; new rows must always set the column explicitly.
        DB::statement('ALTER TABLE documents ALTER COLUMN line_names DROP DEFAULT');

        // Account scope, issue date range, sort order and keyset pagination.
        DB::statement('CREATE INDEX documents_search_order_idx ON documents (account_id, issue_date DESC, id DESC)');

        // Fragment search in contractor (buyer) name and line names, within one account.
        DB::statement(
            'CREATE INDEX documents_search_text_idx ON documents
             USING gin (account_id, buyer_name gin_trgm_ops, line_names gin_trgm_ops)',
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS documents_search_text_idx');
        DB::statement('DROP INDEX IF EXISTS documents_search_order_idx');

        Schema::table('documents', function (Blueprint $table): void {
            $table->dropColumn('line_names');
        });

        // Extensions are left installed: they are database-wide and may be used elsewhere.
    }
};
