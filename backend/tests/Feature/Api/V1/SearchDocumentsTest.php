<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class SearchDocumentsTest extends TestCase
{
    use InvoicingApi;
    use RefreshDatabase;

    #[Test]
    public function filters_work_on_their_own_and_in_any_combination(): void
    {
        $a = $this->invoice('Nabywca S.A.', ['Towar'], '2026-12-01');
        $b = $this->invoice('Hurtownia Sp. z o.o.', ['Usługa transportowa', 'Paleta'], '2026-12-02');
        $c = $this->invoice('Sklep Jan Kowalski', ['Towar'], '2026-12-03');
        // A correction renames the buyer of A; its state still contains the line "Towar".
        $correction = $this->correct($a, ['expected_revision' => 0, 'issue_date' => '2026-12-04', 'buyer' => ['name' => 'Nowa Nazwa S.A.']], 'k')
            ->assertCreated()
            ->json('data.id');
        // Another account's document is never found.
        $this->invoice('Nabywca S.A.', ['Towar'], '2026-12-05', self::OTHER_ACCOUNT);

        $this->assertFound([], [$correction, $c, $b, $a]);
        // Each document is matched by its own data: the old name finds the invoice, the new one the correction.
        $this->assertFound(['contractor_name' => 'NABYWCA'], [$a]);
        $this->assertFound(['contractor_name' => 'nowa nazwa'], [$correction]);
        $this->assertFound(['line_name' => 'towar'], [$correction, $c, $a]);
        $this->assertFound(['line_name' => 'TRANSPORT'], [$b]);
        $this->assertFound(['type' => 'correction'], [$correction]);
        $this->assertFound(['issue_date_from' => '2026-12-02', 'issue_date_to' => '2026-12-03'], [$c, $b]);
        $this->assertFound(['line_name' => 'towar', 'type' => 'invoice', 'issue_date_from' => '2026-12-02'], [$c]);
        $this->assertFound(['contractor_name' => 'sklep', 'line_name' => 'paleta'], []);
    }

    #[Test]
    public function a_result_is_a_summary_of_the_document(): void
    {
        $invoiceId = $this->issueInvoice()->json('data.id');
        $this->correct($invoiceId, ['expected_revision' => 0, 'issue_date' => '2026-12-05', 'lines' => [['action' => 'update', 'position' => 1, 'quantity' => '8']]], 'k');

        $this->search()
            ->assertOk()
            ->assertJsonPath('data.0.type', 'correction')
            ->assertJsonPath('data.0.number', 'KOR/2026/12/000001')
            ->assertJsonPath('data.0.invoice', ['id' => $invoiceId, 'number' => 'FV/2026/12/000001'])
            ->assertJsonPath('data.0.buyer', ['name' => 'Nabywca S.A.', 'nip' => '9876543210'])
            ->assertJsonPath('data.0.totals', ['net' => '800.00', 'vat' => '184.00', 'gross' => '984.00'])
            ->assertJsonPath('data.1.type', 'invoice')
            ->assertJsonMissingPath('data.1.invoice')
            ->assertJsonMissingPath('data.0.lines')
            ->assertJsonPath('meta.next_cursor', null);
    }

    #[Test]
    public function text_search_ignores_the_case_of_polish_letters(): void
    {
        $id = $this->invoice('Łódzka Hurtownia Żywności', ['Śruby ocynkowane'], '2026-12-01');

        $this->assertFound(['contractor_name' => 'łÓDZKA'], [$id]);
        $this->assertFound(['contractor_name' => 'żYWNOŚCI'], [$id]);
        $this->assertFound(['line_name' => 'śRUBY'], [$id]);
    }

    #[Test]
    public function wildcards_typed_by_the_user_are_matched_literally(): void
    {
        $percent = $this->invoice('Firma 100% Polska', ['Towar'], '2026-12-01');
        $this->invoice('Firma Krajowa', ['Towar'], '2026-12-02');

        $this->assertFound(['contractor_name' => '%'], [$percent]);
        $this->assertFound(['contractor_name' => '100%'], [$percent]);
        $this->assertFound(['contractor_name' => 'Firma_'], []);
    }

    /**
     * With OFFSET, a document added between page requests shifts every later page by one, so a
     * document is shown twice. The cursor points at the last document seen, so nothing shifts.
     */
    #[Test]
    public function pages_never_repeat_a_document_even_when_documents_are_added(): void
    {
        $ids = [];
        for ($i = 0; $i < 5; $i++) {
            $ids[] = $this->invoice('Nabywca S.A.', ['Towar'], '2026-12-01');
        }
        // Same issue date for all, so the order is decided by id (tie-breaker), newest first.
        rsort($ids, SORT_STRING);

        $first = $this->search(['limit' => 2])->assertOk();
        $this->invoice('Nabywca S.A.', ['Towar'], '2026-12-31'); // newest, lands before page 1
        $second = $this->search(['limit' => 2, 'cursor' => $first->json('meta.next_cursor')])->assertOk();
        $third = $this->search(['limit' => 2, 'cursor' => $second->json('meta.next_cursor')])->assertOk();

        $this->assertSame($ids, [...self::ids($first), ...self::ids($second), ...self::ids($third)]);
        $this->assertNull($third->json('meta.next_cursor'), 'The last page has no next cursor.');
    }

    #[Test]
    public function invalid_parameters_are_rejected(): void
    {
        $this->search(['type' => 'proforma', 'limit' => '101'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['type', 'limit']);

        // Correct shape, values that are not valid dates or cursors.
        $this->search(['issue_date_from' => '2026-13-01', 'cursor' => 'garbage'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['issue_date_from', 'cursor']);

        $this->search(['limit' => '0'])->assertStatus(422)->assertJsonValidationErrors(['limit']);
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  list<string>  $expectedIds  in the expected order
     */
    private function assertFound(array $query, array $expectedIds): void
    {
        $this->assertSame($expectedIds, self::ids($this->search($query)->assertOk()), 'Query: '.json_encode($query));
    }

    /**
     * @return list<string>
     */
    private static function ids(TestResponse $response): array
    {
        return array_column($response->json('data'), 'id');
    }

    /**
     * @param  list<string>  $lineNames
     */
    private function invoice(string $buyerName, array $lineNames, string $issueDate, string $accountId = self::ACCOUNT): string
    {
        $payload = $this->invoicePayload();
        $payload['buyer']['name'] = $buyerName;
        $payload['issue_date'] = $issueDate;
        $payload['sale_date'] = $issueDate;
        $payload['lines'] = array_map(
            static fn (string $name): array => ['name' => $name, 'quantity' => '1', 'unit_net_price' => '10.00', 'vat_rate' => '23'],
            $lineNames,
        );

        return $this->issueInvoice($payload, (string) Str::uuid(), $accountId)->assertCreated()->json('data.id');
    }
}
