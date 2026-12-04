<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class IssueCorrectionTest extends TestCase
{
    use InvoicingApi;
    use RefreshDatabase;

    /**
     * Example from the task: quantity 10 → 8, then price 100 → 90, then only the buyer address.
     * Each correction is a separate document built on the state left by the previous one.
     */
    #[Test]
    public function the_business_example_gives_three_corrections_built_on_each_other(): void
    {
        $invoiceId = $this->issueInvoice()->json('data.id');

        $this->correct($invoiceId, [
            'expected_revision' => 0,
            'issue_date' => '2026-12-05',
            'reason' => 'Zwrot 2 szt.',
            'lines' => [['action' => 'update', 'position' => 1, 'quantity' => '8']],
        ], 'k1')
            ->assertCreated()
            ->assertJsonPath('data.type', 'correction')
            ->assertJsonPath('data.number', 'KOR/2026/12/000001')
            ->assertJsonPath('data.revision', 1)
            ->assertJsonPath('data.reason', 'Zwrot 2 szt.')
            ->assertJsonPath('data.invoice.id', $invoiceId)
            ->assertJsonPath('data.invoice.number', 'FV/2026/12/000001')
            ->assertJsonPath('data.correction_type', 'decrease')
            ->assertJsonPath('data.lines.0.quantity', '8')
            ->assertJsonPath('data.totals.gross', '984.00')
            ->assertJsonPath('data.differences.lines.0.position', 1)
            ->assertJsonPath('data.differences.lines.0.change', 'modified')
            ->assertJsonPath('data.differences.lines.0.before.quantity', '10')
            ->assertJsonPath('data.differences.lines.0.after.quantity', '8')
            ->assertJsonPath('data.differences.lines.0.difference', ['net' => '-200.00', 'vat' => '-46.00', 'gross' => '-246.00'])
            ->assertJsonPath('data.differences.totals.gross', '-246.00')
            ->assertJsonPath('data.differences.buyer', null);

        $this->correct($invoiceId, [
            'expected_revision' => 1,
            'issue_date' => '2026-12-06',
            'lines' => [['action' => 'update', 'position' => 1, 'unit_net_price' => '90.00']],
        ], 'k2')
            ->assertCreated()
            ->assertJsonPath('data.number', 'KOR/2026/12/000002')
            ->assertJsonPath('data.revision', 2)
            ->assertJsonPath('data.correction_type', 'decrease')
            ->assertJsonPath('data.lines.0.quantity', '8')
            ->assertJsonPath('data.totals.gross', '885.60')
            ->assertJsonPath('data.differences.lines.0.difference', ['net' => '-80.00', 'vat' => '-18.40', 'gross' => '-98.40']);

        $this->correct($invoiceId, [
            'expected_revision' => 2,
            'issue_date' => '2026-12-07',
            'buyer' => ['address' => ['street' => 'ul. Długa 5', 'postal_code' => '80-001', 'city' => 'Gdańsk', 'country_code' => 'PL']],
        ], 'k3')
            ->assertCreated()
            ->assertJsonPath('data.number', 'KOR/2026/12/000003')
            ->assertJsonPath('data.revision', 3)
            ->assertJsonPath('data.correction_type', 'non_financial')
            ->assertJsonPath('data.reason', null)
            ->assertJsonPath('data.buyer.address.city', 'Gdańsk')
            ->assertJsonPath('data.totals.gross', '885.60')
            ->assertJsonPath('data.differences.lines', [])
            ->assertJsonPath('data.differences.totals.gross', '0.00')
            ->assertJsonPath('data.differences.buyer.before.address.city', 'Kraków')
            ->assertJsonPath('data.differences.buyer.after.address.city', 'Gdańsk');

        // Issued documents never change: the invoice row still holds the original state.
        $this->assertDatabaseHas('documents', ['id' => $invoiceId, 'revision' => 0, 'total_gross' => '1230.00', 'buyer_city' => 'Kraków']);
        $this->assertDatabaseCount('documents', 4);
    }

    #[Test]
    public function lines_can_be_added_and_removed_and_positions_are_never_reused(): void
    {
        $invoiceId = $this->issueInvoice()->json('data.id');

        $this->correct($invoiceId, [
            'expected_revision' => 0,
            'issue_date' => '2026-12-05',
            'lines' => [['action' => 'add', 'name' => 'Usługa', 'quantity' => '1', 'unit_net_price' => '50.00', 'vat_rate' => '8']],
        ], 'k1')
            ->assertCreated()
            ->assertJsonPath('data.correction_type', 'increase')
            ->assertJsonPath('data.lines.1.position', 2)
            ->assertJsonPath('data.differences.lines.0.position', 2)
            ->assertJsonPath('data.differences.lines.0.change', 'added')
            ->assertJsonPath('data.differences.lines.0.before', null)
            ->assertJsonPath('data.differences.lines.0.difference.gross', '54.00')
            ->assertJsonPath('data.differences.totals.by_vat_rate.0.vat_rate', '8');

        $this->correct($invoiceId, [
            'expected_revision' => 1,
            'issue_date' => '2026-12-05',
            'lines' => [
                ['action' => 'remove', 'position' => 1],
                ['action' => 'add', 'name' => 'Towar B', 'quantity' => '2', 'unit_net_price' => '10.00', 'vat_rate' => '23'],
            ],
        ], 'k2')
            ->assertCreated()
            ->assertJsonPath('data.correction_type', 'decrease')
            ->assertJsonPath('data.lines.0.position', 2)
            ->assertJsonPath('data.lines.1.position', 3)
            ->assertJsonPath('data.differences.lines.0.position', 1)
            ->assertJsonPath('data.differences.lines.0.change', 'removed')
            ->assertJsonPath('data.differences.lines.0.after', null)
            ->assertJsonPath('data.differences.lines.0.difference.gross', '-1230.00')
            ->assertJsonPath('data.differences.lines.1.position', 3)
            ->assertJsonPath('data.differences.lines.1.change', 'added');
    }

    #[Test]
    public function a_correction_based_on_an_outdated_revision_is_rejected(): void
    {
        $invoiceId = $this->issueInvoice()->json('data.id');
        $this->correct($invoiceId, $this->quantityChange(0, '8'), 'k1')->assertCreated();

        // A second client still sees revision 0 and must refresh the invoice before correcting it.
        $this->correct($invoiceId, $this->quantityChange(0, '9'), 'k2')
            ->assertStatus(409)
            ->assertJsonPath('code', 'revision_conflict')
            ->assertJsonPath('expected_revision', 0)
            ->assertJsonPath('current_revision', 1);

        $this->assertDatabaseCount('documents', 2);
    }

    #[Test]
    public function repeated_request_with_the_same_key_returns_the_first_correction(): void
    {
        $invoiceId = $this->issueInvoice()->json('data.id');

        $first = $this->correct($invoiceId, $this->quantityChange(0, '8'), 'retry-key');
        $this->correct($invoiceId, $this->quantityChange(1, '7'), 'other-key')->assertCreated();
        $replay = $this->correct($invoiceId, $this->quantityChange(0, '8'), 'retry-key');

        $first->assertCreated();
        $replay->assertCreated();
        $this->assertSame($first->json(), $replay->json(), 'The replay returns the first response, although the invoice has changed since.');
        $this->assertDatabaseCount('documents', 3);
        $this->assertDatabaseHas('document_number_sequences', ['account_id' => self::ACCOUNT, 'document_type' => 'correction', 'last_number' => 2]);
    }

    #[Test]
    public function a_key_already_used_for_another_request_is_rejected(): void
    {
        $invoiceId = $this->issueInvoice(key: 'shared-key')->json('data.id');

        // The request hash covers the path, so the invoice's key cannot be reused for its correction.
        $this->correct($invoiceId, $this->quantityChange(0, '8'), 'shared-key')
            ->assertStatus(422)
            ->assertJsonPath('code', 'idempotency_key_reused');

        $this->assertDatabaseCount('documents', 1);
    }

    #[Test]
    public function only_an_existing_invoice_of_the_same_account_can_be_corrected(): void
    {
        $invoiceId = $this->issueInvoice()->json('data.id');
        $correctionId = $this->correct($invoiceId, $this->quantityChange(0, '8'), 'k0')->json('data.id');

        $notFound = [
            'another account' => [$invoiceId, self::OTHER_ACCOUNT],
            'not a uuid' => ['not-a-uuid', self::ACCOUNT],
            'unknown id' => ['0193a0b0-0000-7000-8000-0000000000ff', self::ACCOUNT],
            'a correction instead of an invoice' => [$correctionId, self::ACCOUNT],
        ];

        foreach ($notFound as $case => [$id, $accountId]) {
            $this->correct($id, $this->quantityChange(1, '7'), "key-{$case}", $accountId)
                ->assertNotFound()
                ->assertJsonPath('code', 'invoice_not_found');
        }

        $this->assertDatabaseCount('documents', 2);
    }

    #[Test]
    public function a_rejected_correction_does_not_use_up_a_number(): void
    {
        $invoiceId = $this->issueInvoice()->json('data.id');

        $this->correct($invoiceId, $this->quantityChange(0, '10'), 'k1')
            ->assertStatus(422)
            ->assertJsonPath('code', 'correction_without_changes');

        $this->correct($invoiceId, [...$this->quantityChange(0, '8'), 'issue_date' => '2026-11-30'], 'k2')
            ->assertStatus(422)
            ->assertJsonPath('code', 'correction_before_invoice');

        $this->correct($invoiceId, [...$this->quantityChange(0, '8'), 'lines' => [['action' => 'remove', 'position' => 5]]], 'k3')
            ->assertStatus(422)
            ->assertJsonPath('code', 'line_not_found');

        $this->correct($invoiceId, $this->quantityChange(0, '8'), 'k4')
            ->assertCreated()
            ->assertJsonPath('data.number', 'KOR/2026/12/000001');
    }

    #[Test]
    public function request_errors_are_reported_under_request_paths(): void
    {
        $invoiceId = $this->issueInvoice()->json('data.id');

        // Wrong shape of the JSON.
        $this->correct($invoiceId, [
            'issue_date' => '2026-12-05',
            'buyer' => ['nip' => '1234563218', 'address' => ['street' => 'ul. Nowa 3']],
            'lines' => [
                ['action' => 'change', 'position' => 1],
                ['action' => 'add', 'quantity' => '1', 'unit_net_price' => '1.00', 'vat_rate' => '23'],
                ['action' => 'update', 'quantity' => 8],
            ],
        ], 'k1')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['expected_revision', 'buyer.nip', 'buyer.address.city', 'lines.0.action', 'lines.1.name', 'lines.2.position', 'lines.2.quantity']);

        // Correct shape, values break domain rules.
        $this->correct($invoiceId, [
            'expected_revision' => 0,
            'issue_date' => '2026-12-05',
            'lines' => [['action' => 'update', 'position' => 1, 'quantity' => '0', 'unit_net_price' => '1.999']],
        ], 'k2')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['lines.0.quantity', 'lines.0.unit_net_price']);

        $this->assertDatabaseCount('documents', 1);
    }

    /**
     * @return array<string, mixed>
     */
    private function quantityChange(int $expectedRevision, string $quantity): array
    {
        return [
            'expected_revision' => $expectedRevision,
            'issue_date' => '2026-12-05',
            'lines' => [['action' => 'update', 'position' => 1, 'quantity' => $quantity]],
        ];
    }
}
