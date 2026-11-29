<?php

namespace Tests\Fixtures;

use Closure;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

final class DatabaseSetupProbe extends TestCase
{
    use DatabaseTransactions;

    public Closure $configure;
    public bool $transactionAttempted = false;

    public function createApplication(): Application
    {
        $app = parent::createApplication();
        ($this->configure)($app);

        return $app;
    }

    public function bootProbe(): void
    {
        try {
            parent::setUp();
        } finally {
            parent::tearDown();
        }
    }

    public function beginDatabaseTransaction(): void
    {
        // Record Laravel reaching the trait without starting a real transaction.
        $this->transactionAttempted = true;
    }
}
