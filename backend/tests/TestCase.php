<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\ParallelTesting;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    final protected function refreshApplication(): void
    {
        parent::refreshApplication();

        // This hook precedes Laravel's parallel callbacks and database traits.
        $config = $this->app['config'];
        $config->set('filesystems.disks.attachments.root', storage_path('framework/testing/disks/attachments'));
        if (! $this->app->environment('testing') || $this->app->configurationIsCached()
            || $this->app->make(ParallelTesting::class)->token()
            || $config->get('database.default') !== 'pgsql'
            || $config->get('database.connections.pgsql.driver') !== 'pgsql'
            || $config->get('database.connections.pgsql.database') !== 'support_desk_test'
            || $config->get('database.connections.pgsql.url')
            || $config->get('database.connections.pgsql.read')
            || $config->get('database.connections.pgsql.write')) {
            throw new RuntimeException('Tests require uncached testing configuration for support_desk_test on a single PostgreSQL connection.');
        }

        // Traits must not resolve an alternative connection from the application configuration.
        $config->set('database.connections', ['pgsql' => $config->get('database.connections.pgsql')]);
        $connection = $this->app['db']->connection();
        if ($connection->getDriverName() !== 'pgsql') {
            throw new RuntimeException('The writer for support_desk_test must use the pgsql driver.');
        }

        try {
            $identity = $connection->selectOne(
                <<<'SQL'
                SELECT current_database() AS name, current_user AS role, session_user AS login,
                       r.rolsuper OR r.rolcreatedb OR r.rolcreaterole OR r.rolreplication OR r.rolbypassrls
                           OR has_database_privilege(session_user, 'support_desk', 'CONNECT')
                           OR EXISTS (SELECT FROM pg_catalog.pg_auth_members WHERE member = r.oid) AS unsafe
                FROM pg_catalog.pg_roles r WHERE r.rolname = session_user
                SQL,
                [],
                false
            );
        } catch (\Throwable) {
            throw new RuntimeException('Could not verify the PostgreSQL write connection before test setup.');
        }

        if ($identity === null || $identity->unsafe !== false || $identity->name !== 'support_desk_test'
            || $identity->role !== 'support_desk_test_user'
            || $identity->login !== 'support_desk_test_user') {
            throw new RuntimeException('Tests must connect to support_desk_test as support_desk_test_user.');
        }
    }
}
