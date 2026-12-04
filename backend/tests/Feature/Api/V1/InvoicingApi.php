<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use Illuminate\Testing\TestResponse;

/**
 * Calls to the invoicing API with the required headers, and the invoice from the task's example.
 */
trait InvoicingApi
{
    private const string ACCOUNT = '0193a0b0-0000-7000-8000-000000000001';

    private const string OTHER_ACCOUNT = '9b2f6a1e-3c4d-4e5f-8a6b-7c8d9e0f1a2b';

    /**
     * @param  array<string, mixed>|null  $payload  defaults to invoicePayload()
     */
    private function issueInvoice(?array $payload = null, string $key = 'invoice-key', string $accountId = self::ACCOUNT): TestResponse
    {
        return $this->postJson('/api/v1/invoices', $payload ?? $this->invoicePayload(), [
            'X-Account-Id' => $accountId,
            'Idempotency-Key' => $key,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function correct(string $invoiceId, array $payload, string $key, string $accountId = self::ACCOUNT): TestResponse
    {
        return $this->postJson("/api/v1/invoices/{$invoiceId}/corrections", $payload, [
            'X-Account-Id' => $accountId,
            'Idempotency-Key' => $key,
        ]);
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function search(array $query = [], string $accountId = self::ACCOUNT): TestResponse
    {
        return $this->getJson('/api/v1/documents?'.http_build_query($query), ['X-Account-Id' => $accountId]);
    }

    private function showDocument(string $documentId, string $accountId = self::ACCOUNT): TestResponse
    {
        return $this->getJson("/api/v1/documents/{$documentId}", ['X-Account-Id' => $accountId]);
    }

    /**
     * Example from the task: 10 pcs × 100 PLN net, 23% VAT.
     *
     * @return array<string, mixed>
     */
    private function invoicePayload(): array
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
