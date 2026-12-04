<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ShowDocumentTest extends TestCase
{
    use InvoicingApi;
    use RefreshDatabase;

    /**
     * Later corrections do not change what an earlier document shows: each document is the
     * state of its own revision.
     */
    #[Test]
    public function each_document_shows_the_state_of_its_own_revision(): void
    {
        $invoiceId = $this->issueInvoice()->json('data.id');
        $k1 = $this->correct($invoiceId, $this->change(0, ['quantity' => '8']), 'k1')->json('data.id');
        $k2 = $this->correct($invoiceId, $this->change(1, ['unit_net_price' => '90.00']), 'k2')->json('data.id');

        $this->showDocument($invoiceId)
            ->assertOk()
            ->assertJsonPath('data.type', 'invoice')
            ->assertJsonPath('data.revision', 0)
            ->assertJsonPath('data.lines.0.quantity', '10')
            ->assertJsonPath('data.totals.gross', '1230.00')
            ->assertJsonMissingPath('data.differences');

        $this->showDocument($k1)
            ->assertOk()
            ->assertJsonPath('data.revision', 1)
            ->assertJsonPath('data.lines.0.quantity', '8')
            ->assertJsonPath('data.lines.0.unit_net_price', '100.00')
            ->assertJsonPath('data.totals.gross', '984.00')
            ->assertJsonPath('data.differences.totals.gross', '-246.00');

        $this->showDocument($k2)
            ->assertOk()
            ->assertJsonPath('data.revision', 2)
            ->assertJsonPath('data.invoice', ['id' => $invoiceId, 'number' => 'FV/2026/12/000001'])
            ->assertJsonPath('data.correction_type', 'decrease')
            ->assertJsonPath('data.lines.0.unit_net_price', '90.00')
            ->assertJsonPath('data.totals.gross', '885.60')
            ->assertJsonPath('data.differences.totals.gross', '-98.40');
    }

    #[Test]
    public function a_missing_document_or_one_of_another_account_is_not_found(): void
    {
        $invoiceId = $this->issueInvoice()->json('data.id');

        $this->showDocument($invoiceId, self::OTHER_ACCOUNT)
            ->assertNotFound()
            ->assertJsonPath('code', 'document_not_found');
        $this->showDocument('0193a0b0-0000-7000-8000-00000000ffff')->assertNotFound();
        $this->showDocument('not-a-uuid')->assertNotFound();
    }

    /**
     * @param  array<string, string>  $fields
     * @return array<string, mixed>
     */
    private function change(int $expectedRevision, array $fields): array
    {
        return [
            'expected_revision' => $expectedRevision,
            'issue_date' => '2026-12-05',
            'lines' => [['action' => 'update', 'position' => 1, ...$fields]],
        ];
    }
}
