<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class IssueInvoiceTest extends TestCase
{
    use RefreshDatabase;

    private const string ACCOUNT = '0193a0b0-0000-7000-8000-000000000001';

    private const string OTHER_ACCOUNT = '9b2f6a1e-3c4d-4e5f-8a6b-7c8d9e0f1a2b';

    #[Test]
    public function it_issues_an_invoice_and_calculates_amounts(): void
    {
        $response = $this->issue($this->payload(), 'key-1');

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
        $this->issue($this->payload(), 'key-1')->assertJsonPath('data.number', 'FV/2026/12/000001');
        $this->issue($this->payload(), 'key-2')->assertJsonPath('data.number', 'FV/2026/12/000002');
        $this->issue($this->payload(), 'key-1', self::OTHER_ACCOUNT)->assertJsonPath('data.number', 'FV/2026/12/000001');
    }

    #[Test]
    public function repeated_request_with_the_same_key_does_not_create_a_duplicate(): void
    {
        $first = $this->issue($this->payload(), 'retry-key');
        $second = $this->issue($this->payload(), 'retry-key');

        $first->assertCreated();
        $second->assertCreated();
        $this->assertSame($first->json(), $second->json(), 'The replay returns exactly the first response.');
        $this->assertDatabaseCount('documents', 1);
        $this->assertDatabaseHas('document_number_sequences', ['account_id' => self::ACCOUNT, 'last_number' => 1]);
    }

    #[Test]
    public function the_same_key_with_a_different_request_is_rejected(): void
    {
        $this->issue($this->payload(), 'reused-key')->assertCreated();

        $changed = $this->payload();
        $changed['lines'][0]['quantity'] = '5';

        $this->issue($changed, 'reused-key')
            ->assertStatus(422)
            ->assertJsonPath('code', 'idempotency_key_reused');
        $this->assertDatabaseCount('documents', 1);
    }

    #[Test]
    public function account_and_idempotency_headers_are_required(): void
    {
        $this->postJson('/api/v1/invoices', $this->payload(), ['Idempotency-Key' => 'k'])
            ->assertStatus(400)
            ->assertJsonPath('code', 'missing_account_id');

        $this->postJson('/api/v1/invoices', $this->payload(), ['X-Account-Id' => 'not-a-uuid', 'Idempotency-Key' => 'k'])
            ->assertStatus(400)
            ->assertJsonPath('code', 'invalid_account_id');

        $this->postJson('/api/v1/invoices', $this->payload(), ['X-Account-Id' => self::ACCOUNT])
            ->assertStatus(400)
            ->assertJsonPath('code', 'missing_idempotency_key');

        $this->assertDatabaseCount('documents', 0);
    }

    #[Test]
    public function domain_errors_are_reported_under_request_paths(): void
    {
        $payload = $this->payload();
        $payload['buyer']['nip'] = '1234567890';
        $payload['lines'][0]['quantity'] = '0';
        $payload['lines'][0]['unit_net_price'] = '10.999';

        $this->issue($payload, 'key-1')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['buyer.nip', 'lines.0.quantity', 'lines.0.unit_net_price']);

        $this->assertDatabaseCount('documents', 0);
        $this->assertDatabaseCount('document_number_sequences', 0);
    }

    #[Test]
    public function amounts_must_be_sent_as_strings(): void
    {
        $payload = $this->payload();
        $payload['lines'][0]['quantity'] = 10;
        $payload['lines'][0]['unit_net_price'] = 100.0;

        $this->issue($payload, 'key-1')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['lines.0.quantity', 'lines.0.unit_net_price']);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function issue(array $payload, string $idempotencyKey, string $accountId = self::ACCOUNT): TestResponse
    {
        return $this->postJson('/api/v1/invoices', $payload, [
            'X-Account-Id' => $accountId,
            'Idempotency-Key' => $idempotencyKey,
        ]);
    }

    /**
     * Example from the task: 10 pcs × 100 PLN net, 23% VAT.
     *
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        return [
            'issue_date' => '2026-12-01',
            'sale_date' => '2026-12-01',
            'currency' => 'PLN',
            'seller' => [
                'name' => 'Sprzedawca Sp. z o.o.',
                'nip' => '1234563218',
                'address' => ['street' => 'ul. Prosta 1', 'postal_code' => '00-001', 'city' => 'Warszawa', 'country_code' => 'PL'],
            ],
            'buyer' => [
                'name' => 'Nabywca S.A.',
                'nip' => '9876543210',
                'address' => ['street' => 'ul. Krzywa 2', 'postal_code' => '30-002', 'city' => 'Kraków', 'country_code' => 'PL'],
            ],
            'lines' => [
                ['name' => 'Towar', 'quantity' => '10', 'unit_net_price' => '100.00', 'vat_rate' => '23'],
            ],
        ];
    }
}
