<?php

use App\Actions\Tickets\ClaimTicket;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use PHPUnit\TextUI\Configuration\PhpHandler;
use PHPUnit\TextUI\XmlConfiguration\Loader;
use Tests\TestCase;

require dirname(__DIR__, 2).'/vendor/autoload.php';

// Use the same XML settings and pre-write guard as the parent, on a fresh TCP connection.
$xml = (new Loader)->load(realpath('phpunit.xml'));
(new PhpHandler)->handle($xml->php());

$worker = new class('claim') extends TestCase
{
    public function claim(int $agentId, int $ticketId): void
    {
        $this->refreshApplication();
        DB::statement("SET lock_timeout = '20s'");
        $agent = User::findOrFail($agentId);
        $ticket = Ticket::findOrFail($ticketId);
        echo DB::selectOne('SELECT pg_backend_pid() AS pid')->pid, PHP_EOL;
        flush();

        try {
            app(ClaimTicket::class)->execute($agent, $ticket);
            echo 'claimed', PHP_EOL;
        } catch (AuthorizationException) {
            echo 'denied', PHP_EOL;
        }
    }
};

$worker->claim((int) $argv[1], (int) $argv[2]);
