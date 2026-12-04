<?php

use App\Actions\Admin\SaveCatalogEntry;
use App\Actions\Tickets\ClaimTicket;
use App\Enums\AdminCatalog;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\TextUI\Configuration\PhpHandler;
use PHPUnit\TextUI\XmlConfiguration\Loader;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

require dirname(__DIR__, 2).'/vendor/autoload.php';

(new PhpHandler)->handle((new Loader)->load(realpath('phpunit.xml'))->php());
(new class('runRace') extends TestCase
{
    public function runRace(string $mode, int $actorId, int $resourceId, int $parent): void
    {
        $this->refreshApplication();
        DB::statement("SET lock_timeout = '15s'");
        $actor = User::findOrFail($actorId);
        echo DB::scalar('SELECT pg_backend_pid()'), PHP_EOL;
        flush();
        try {
            match ($mode) {
                'claim' => app(ClaimTicket::class)->execute($actor, Ticket::findOrFail($resourceId)),
                'demote' => app(SaveCatalogEntry::class)->execute($actor, AdminCatalog::Users, $actorId, ['role' => 'USER']),
                'parent' => app(SaveCatalogEntry::class)->execute($actor, AdminCatalog::Categories, $resourceId, ['parent_id' => $parent]),
            };
            echo 'success';
        } catch (HttpException $error) {
            echo $error->getStatusCode();
        } catch (AuthorizationException) {
            echo 'denied';
        } catch (ValidationException) {
            echo 'invalid';
        }
    }
})->runRace($argv[1], (int) $argv[2], (int) $argv[3], (int) $argv[4]);
