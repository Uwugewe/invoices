<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A real lock timeout needs two open transactions, which a single test process cannot hold
 * (RefreshDatabase wraps the test in one transaction). This test checks only the mapping
 * of PostgreSQL's 55P03 error to the HTTP response, without touching the database.
 */
final class LockTimeoutResponseTest extends TestCase
{
    #[Test]
    public function a_lock_timeout_is_reported_as_a_temporary_failure(): void
    {
        $lockNotAvailable = new class extends \PDOException
        {
            public function __construct()
            {
                parent::__construct('SQLSTATE[55P03]: Lock not available: canceling statement due to lock timeout');
                $this->code = '55P03';
            }
        };

        $response = $this->app->make(ExceptionHandler::class)->render(
            Request::create('/api/v1/invoices/x/corrections', 'POST'),
            new QueryException('pgsql', 'SELECT … FOR UPDATE', [], $lockNotAvailable),
        );

        TestResponse::fromBaseResponse($response)
            ->assertStatus(503)
            ->assertHeader('Retry-After', '5')
            ->assertJsonPath('code', 'lock_timeout');
    }
}
