<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Sends simultaneous requests to the running API (nginx → php-fpm → PostgreSQL) and checks the
 * results. Feature tests cannot show a real race: with RefreshDatabase a test is one transaction
 * on one connection, so its requests never run at the same time.
 *
 * Each scenario uses a new account, so numbering starts at 1 and runs do not affect each other.
 * The created documents stay in the database.
 */
final class SimulateConcurrency extends Command
{
    protected $signature = 'invoices:simulate-concurrency
        {--url=http://nginx : API address as seen from the app container}
        {--requests=10 : Simultaneous requests in each scenario}';

    protected $description = 'Send simultaneous requests to the API and check numbering, idempotency and revision conflicts';

    private bool $failed = false;

    public function handle(): int
    {
        $requests = max(2, (int) $this->option('requests'));

        try {
            Http::timeout(5)->get($this->url('/up'))->throw(); // fail fast when the API is not running
            $this->numbering($requests);
            $this->retries($requests);
            $this->corrections($requests);
        } catch (ConnectionException|RequestException $e) {
            $this->components->error("Cannot reach the API at {$this->option('url')}. Is it running (docker compose up)? {$e->getMessage()}");

            return self::FAILURE;
        }

        return $this->failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Invoices issued at the same time get consecutive numbers, without gaps or duplicates.
     */
    private function numbering(int $requests): void
    {
        $this->components->info("1. {$requests} invoices issued at the same time, each with its own Idempotency-Key");

        $account = (string) Str::uuid7();
        $responses = $this->simultaneously($requests, fn (Pool $pool, int $i) => $this->client($account, "invoice-{$i}", $pool)
            ->post($this->url('/api/v1/invoices'), $this->invoice()));

        $numbers = $this->values($responses, 'data.number');
        $sequence = array_map(static fn (string $number): int => (int) Str::afterLast($number, '/'), $numbers);
        sort($sequence);

        $this->check('every request issued an invoice (201)', $this->count($responses, 201) === $requests);
        $this->check('numbers are 1…'.$requests.', without gaps or duplicates', $sequence === range(1, $requests));
    }

    /**
     * The same request sent many times at once (a client retrying) creates one document.
     */
    private function retries(int $requests): void
    {
        $this->components->info("2. The same invoice request sent {$requests} times at once with the same Idempotency-Key");

        $account = (string) Str::uuid7();
        $responses = $this->simultaneously($requests, fn (Pool $pool) => $this->client($account, 'retried-invoice', $pool)
            ->post($this->url('/api/v1/invoices'), $this->invoice()));

        $stored = Http::withHeaders(['X-Account-Id' => $account])->acceptJson()
            ->get($this->url('/api/v1/documents'), ['limit' => 100])
            ->json('data');

        $this->check('every request got 201', $this->count($responses, 201) === $requests);
        $this->check('every response has the same document', count(array_unique($this->values($responses, 'data.id'))) === 1);
        $this->check('the account has exactly one document', is_array($stored) && count($stored) === 1);
    }

    /**
     * Corrections of the same invoice sent at once, all based on revision 0: one wins, the others
     * are told that their data is outdated. Rejected corrections do not use up numbers.
     */
    private function corrections(int $requests): void
    {
        $this->components->info("3. {$requests} corrections of the same invoice sent at once, all with expected_revision 0");

        $account = (string) Str::uuid7();
        $invoiceId = $this->client($account, 'invoice')
            ->post($this->url('/api/v1/invoices'), $this->invoice())
            ->json('data.id');

        if (! is_string($invoiceId)) {
            $this->check('the invoice to correct was issued', false);

            return;
        }

        $corrections = $this->url("/api/v1/invoices/{$invoiceId}/corrections");
        $responses = $this->simultaneously($requests, fn (Pool $pool, int $i) => $this->client($account, "correction-{$i}", $pool)
            ->post($corrections, $this->quantityChange(0, '8')));

        $conflicts = array_filter(
            $responses,
            static fn (mixed $response): bool => $response instanceof Response && $response->status() === 409 && $response->json('code') === 'revision_conflict',
        );
        $next = $this->client($account, 'next-correction')
            ->post($corrections, $this->quantityChange(1, '7'));

        $this->check('exactly one correction was issued (201)', $this->count($responses, 201) === 1);
        $this->check('the other '.($requests - 1).' got 409 revision_conflict', count($conflicts) === $requests - 1);
        $this->check(
            'the next correction gets number 2, so rejected ones used no numbers',
            $next->status() === 201 && Str::endsWith((string) $next->json('data.number'), '/000002'),
        );
    }

    /**
     * Sends all requests at once and waits for all responses.
     *
     * @param  callable(Pool, int): mixed  $request
     * @return array<int, Response|\Throwable>
     */
    private function simultaneously(int $requests, callable $request): array
    {
        $responses = Http::pool(static fn (Pool $pool): array => array_map(
            static fn (int $i): mixed => $request($pool, $i),
            range(1, $requests),
        ));

        $this->line('   statuses: '.$this->statuses($responses));

        return $responses;
    }

    /**
     * A request with the API headers: sent at once when $pool is null, otherwise added to the pool.
     */
    private function client(string $account, string $idempotencyKey, ?Pool $pool = null): PendingRequest
    {
        $headers = ['X-Account-Id' => $account, 'Idempotency-Key' => $idempotencyKey];

        return ($pool === null ? Http::withHeaders($headers) : $pool->withHeaders($headers))->acceptJson();
    }

    /**
     * @param  array<int, Response|\Throwable>  $responses
     */
    private function statuses(array $responses): string
    {
        $statuses = array_map(
            static fn (mixed $response): string => $response instanceof Response ? (string) $response->status() : 'no response ('.class_basename($response).')',
            $responses,
        );
        $counts = array_count_values($statuses);
        ksort($counts);

        return implode(', ', array_map(static fn (string $status, int $count): string => "{$status} × {$count}", array_keys($counts), $counts));
    }

    /**
     * @param  array<int, Response|\Throwable>  $responses
     */
    private function count(array $responses, int $status): int
    {
        return count(array_filter($responses, static fn (mixed $response): bool => $response instanceof Response && $response->status() === $status));
    }

    /**
     * @param  array<int, Response|\Throwable>  $responses
     * @return list<string>
     */
    private function values(array $responses, string $path): array
    {
        $values = array_map(static fn (mixed $response): mixed => $response instanceof Response ? $response->json($path) : null, $responses);

        return array_values(array_filter($values, is_string(...)));
    }

    private function check(string $description, bool $passed): void
    {
        $this->components->twoColumnDetail($description, $passed ? '<fg=green;options=bold>OK</>' : '<fg=red;options=bold>FAIL</>');
        $this->failed = $this->failed || ! $passed;
    }

    private function url(string $path): string
    {
        return rtrim((string) $this->option('url'), '/').$path;
    }

    /**
     * @return array<string, mixed>
     */
    private function invoice(): array
    {
        $today = now()->toDateString();

        return [
            'issue_date' => $today,
            'sale_date' => $today,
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

    /**
     * @return array<string, mixed>
     */
    private function quantityChange(int $expectedRevision, string $quantity): array
    {
        return [
            'expected_revision' => $expectedRevision,
            'issue_date' => now()->toDateString(),
            'lines' => [['action' => 'update', 'position' => 1, 'quantity' => $quantity]],
        ];
    }
}
