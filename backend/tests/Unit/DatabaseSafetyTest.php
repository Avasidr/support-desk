<?php

namespace Tests\Unit;

use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Foundation\Application;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\Fixtures\DatabaseSetupProbe;

final class DatabaseSafetyTest extends TestCase
{
    public function test_phpunit_target_takes_precedence_over_inherited_environment(): void
    {
        // A fresh PHP process also populates $_SERVER from its inherited environment.
        $script = <<<'PHP'
            require 'vendor/autoload.php';
            $xml = (new PHPUnit\TextUI\XmlConfiguration\Loader)->load(realpath('phpunit.xml'));
            (new PHPUnit\TextUI\Configuration\PhpHandler)->handle($xml->php());
            $app = require 'bootstrap/app.php';
            (new Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables)->bootstrap($app);
            (new Illuminate\Foundation\Bootstrap\LoadConfiguration)->bootstrap($app);
            echo json_encode([
                $app->environment('testing'),
                $app['config']->get('database.default') === 'pgsql',
                $app['config']->get('database.connections.pgsql.database') === 'support_desk_test',
                (bool) $app['config']->get('database.connections.pgsql.url'),
                $app['config']->get('session.driver'),
                $app['config']->get('cache.default'),
                $app['config']->get('queue.default'),
                $app['config']->get('mail.default'),
                env('BROADCAST_CONNECTION'),
            ]);
            PHP;
        $process = new Process([PHP_BINARY, '-r', $script], dirname(__DIR__, 2), [
            'APP_ENV' => 'local',
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => 'support_desk',
            'DB_URL' => 'pgsql://localhost/support_desk',
            'SESSION_DRIVER' => 'database',
            'CACHE_STORE' => 'redis',
            'QUEUE_CONNECTION' => 'database',
            'MAIL_MAILER' => 'smtp',
            'BROADCAST_CONNECTION' => 'log',
        ]);
        $this->assertSame(0, $process->run());
        $this->assertSame([true, true, true, true, 'array', 'array', 'sync', 'array', null], json_decode($process->getOutput(), true));
    }

    public static function targets(): array
    {
        return [
            'valid writer' => [[], 'testing', false, 'support_desk_test', true],
            'wrong environment' => [[], 'local', false, null, false],
            'cached configuration' => [[], 'testing', true, null, false],
            'wrong driver' => [['database.connections.pgsql.driver' => 'sqlite'], 'testing', false, null, false],
            'wrong database' => [['database.connections.pgsql.database' => 'support_desk'], 'testing', false, null, false],
            'separate writer' => [['database.connections.pgsql.write' => ['host' => 'other']], 'testing', false, null, false],
            'separate reader' => [['database.connections.pgsql.read' => ['host' => 'other']], 'testing', false, null, false],
            'elevated test login' => [[], 'testing', false, 'support_desk_test', false, 'support_desk_test_user', 'support_desk_test_user', true],
            'URL override' => [['database.connections.pgsql.url' => 'pgsql://localhost/support_desk'], 'testing', false, null, false],
            'server reports development' => [[], 'testing', false, 'support_desk', false],
            'administrative writer' => [[], 'testing', false, 'support_desk_test', false, 'support_desk_admin'],
            'administrative login assuming test role' => [
                [], 'testing', false, 'support_desk_test', false, 'support_desk_test_user', 'support_desk_admin',
            ],
        ];
    }

    #[DataProvider('targets')]
    public function test_guard_runs_before_transaction_trait(
        array $settings, string $environment, bool $cached, ?string $actualDatabase, bool $allowed,
        string $role = 'support_desk_test_user', string $login = 'support_desk_test_user', bool $unsafe = false
    ): void {
        $writer = $this->createMock(Connection::class);
        $writer->method('getDriverName')->willReturn('pgsql');
        $writer->expects($actualDatabase === null ? $this->never() : $this->once())
            ->method('selectOne')->with($this->stringContains('current_database()'), [], false)
            ->willReturn((object) ['name' => $actualDatabase, 'role' => $role, 'login' => $login, 'unsafe' => $unsafe]);

        $manager = $this->createStub(DatabaseManager::class);
        $manager->method('connection')->willReturn($writer);
        $manager->method('getConnections')->willReturn([]);
        $probe = new DatabaseSetupProbe('bootProbe');
        $probe->configure = static function (Application $app) use ($settings, $environment, $cached, $manager): void {
            $app->instance('env', $environment);
            $app->instance('config_loaded_from_cache', $cached);
            $app->instance('db', $manager);
            $app['config']->set($settings);
        };

        try {
            $probe->bootProbe();
            $this->assertTrue($allowed, 'An unsafe configuration reached trait setup.');
        } catch (RuntimeException $exception) {
            $this->assertFalse($allowed, $exception->getMessage());
            $this->assertStringContainsString('support_desk_test', $exception->getMessage());
        }
        $this->assertSame($allowed, $probe->transactionAttempted);
    }

    public function test_parallel_coordinator_stops_before_application_bootstrap(): void
    {
        $script = <<<'PHP'
            require 'vendor/autoload.php';
            try {
                require 'bootstrap/app.php';
            } catch (RuntimeException $exception) {
                echo $exception->getMessage();
                exit(0);
            }
            exit(1);
            PHP;
        $process = new Process([PHP_BINARY, '-r', $script], dirname(__DIR__, 2), ['LARAVEL_PARALLEL_TESTING' => '1']);
        $this->assertSame(0, $process->run());
        $this->assertSame('Support Desk requires single-process database tests.', $process->getOutput());
    }
}
