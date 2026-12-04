<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class IssueInvoiceTest extends TestCase
{
    use InvoicingApi;
    use RefreshDatabase;

    #[Test]
    public function it_issues_an_invoice_and_calculates_amounts(): void
    {
        $response = $this->issueInvoice(key: 'key-1');

        $response->assertCreated()
            ->assertJsonPath('data.type', 'invoice')
            ->assertJsonPath('data.number', 'FV/2026/12/000001')
            ->assertJsonPath('data.revision', 0)
            ->assertJsonPath('data.buyer.nip', '9876543210')
            ->assertJsonPath('data.lines.0.position', 1)
            ->assertJsonPath('data.lines.0.quantity', '10')
            ->assertJsonPath('data.lines.0.net', '1000.00')
            ->assertJsonPath('data.lines.0.vat', '230.00')
            ->assertJsonPath('data.lines.0.gross', '1230.00')
            ->assertJsonPath('data.totals.gross', '1230.00')
            ->assertJsonPath('data.totals.by_vat_rate.0.vat_rate', '23');

        $id = $response->json('data.id');
        $this->assertDatabaseHas('documents', ['id' => $id, 'invoice_id' => $id, 'revision' => 0, 'total_gross' => '1230.00']);
        $this->assertDatabaseHas('document_lines', ['document_id' => $id, 'position' => 1, 'gross' => '1230.00']);
    }

    #[Test]
    public function numbering_is_consecutive_and_separate_per_account(): void
    {
        $this->issueInvoice(key: 'key-1')->assertJsonPath('data.number', 'FV/2026/12/000001');
        $this->issueInvoice(key: 'key-2')->assertJsonPath('data.number', 'FV/2026/12/000002');
        $this->issueInvoice(key: 'key-1', accountId: self::OTHER_ACCOUNT)->assertJsonPath('data.number', 'FV/2026/12/000001');
    }

    #[Test]
    public function repeated_request_with_the_same_key_does_not_create_a_duplicate(): void
    {
        $first = $this->issueInvoice(key: 'retry-key');
        $second = $this->issueInvoice(key: 'retry-key');

        $first->assertCreated();
        $second->assertCreated();
        $this->assertSame($first->json(), $second->json(), 'The replay returns exactly the first response.');
        $this->assertDatabaseCount('documents', 1);
        $this->assertDatabaseHas('document_number_sequences', ['account_id' => self::ACCOUNT, 'last_number' => 1]);
    }

    #[Test]
    public function the_same_key_with_a_different_request_is_rejected(): void
    {
        $this->issueInvoice(key: 'reused-key')->assertCreated();

        $changed = $this->invoicePayload();
        $changed['lines'][0]['quantity'] = '5';

        $this->issueInvoice($changed, 'reused-key')
            ->assertStatus(422)
            ->assertJsonPath('code', 'idempotency_key_reused');
        $this->assertDatabaseCount('documents', 1);
    }

    #[Test]
    public function account_and_idempotency_headers_are_required(): void
    {
        $this->postJson('/api/v1/invoices', $this->invoicePayload(), ['Idempotency-Key' => 'k'])
            ->assertStatus(400)
            ->assertJsonPath('code', 'missing_account_id');

        $this->postJson('/api/v1/invoices', $this->invoicePayload(), ['X-Account-Id' => 'not-a-uuid', 'Idempotency-Key' => 'k'])
            ->assertStatus(400)
            ->assertJsonPath('code', 'invalid_account_id');

        $this->postJson('/api/v1/invoices', $this->invoicePayload(), ['X-Account-Id' => self::ACCOUNT])
            ->assertStatus(400)
            ->assertJsonPath('code', 'missing_idempotency_key');

        $this->assertDatabaseCount('documents', 0);
    }

    #[Test]
    public function domain_errors_are_reported_under_request_paths(): void
    {
        $payload = $this->invoicePayload();
        $payload['buyer']['nip'] = '1234567890';
        $payload['lines'][0]['quantity'] = '0';
        $payload['lines'][0]['unit_net_price'] = '10.999';

        $this->issueInvoice($payload, 'key-1')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['buyer.nip', 'lines.0.quantity', 'lines.0.unit_net_price']);

        $this->assertDatabaseCount('documents', 0);
        $this->assertDatabaseCount('document_number_sequences', 0);
    }

    #[Test]
    public function amounts_must_be_sent_as_strings(): void
    {
        $payload = $this->invoicePayload();
        $payload['lines'][0]['quantity'] = 10;
        $payload['lines'][0]['unit_net_price'] = 100.0;

        $this->issueInvoice($payload, 'key-1')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['lines.0.quantity', 'lines.0.unit_net_price']);
    }
}
