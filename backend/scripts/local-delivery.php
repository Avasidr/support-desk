<?php

use App\Jobs\RefreshTicketWorkspace;
use App\Jobs\SendTicketMail;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Queue\DatabaseQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\Console\Output\ConsoleOutput;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$mode = $argv[1] ?? 'check';

if (! in_array($mode, ['check', 'work'], true) || ! $app->environment('local') || $app->configurationIsCached()
    || config('app.debug') || config('session.driver') !== 'database' || config('session.table') !== 'sessions'
    || (config('session.connection') ?? config('database.default')) !== config('database.default')
    || ! config('ticket_delivery.mail') || ! config('ticket_delivery.realtime')
    || config('ticket_delivery.frontend') !== 'http://127.0.0.1:5173'
    || config('mail.mailers.ticket-mailpit.host') !== '127.0.0.1' || config('mail.mailers.ticket-mailpit.port') !== 1025
    || config('reverb.servers.reverb.host') !== '127.0.0.1' || (int) config('reverb.servers.reverb.port') !== 8080
    || config('broadcasting.connections.reverb.options.host') !== '127.0.0.1'
    || config('broadcasting.connections.reverb.options.scheme') !== 'http'
    || (int) config('broadcasting.connections.reverb.options.port') !== 8080
    || config('reverb.apps.apps.0.allowed_origins') !== ['127.0.0.1']) {
    throw new RuntimeException('Check local delivery configuration, session storage, loopback endpoints and APP_DEBUG=false.');
}

$queue = Queue::connection('ticket-delivery');
$identity = DB::selectOne('SELECT current_database() AS db, current_user AS role, session_user AS login', [], false);
if (! $queue instanceof DatabaseQueue || $queue->getDatabase() !== DB::connection()
    || $identity->db !== 'support_desk' || $identity->role !== 'support_desk_app' || $identity->login !== $identity->role
    || config('queue.connections.ticket-delivery.after_commit') !== false
    || config('queue.connections.ticket-delivery.queue') !== 'ticket-delivery' || config('queue.connections.ticket-delivery.table') !== 'jobs') {
    throw new RuntimeException('Expected the restricted development writer and transactional ticket queue.');
}

$pending = DB::table('jobs')->count();
$failed = DB::table('failed_jobs')->count();
echo "PostgreSQL support_desk / support_desk_app. Pending: {$pending}. Failed: {$failed}.\n";
foreach (DB::table('jobs')->select('id', 'queue', 'payload')->lazyById() as $row) {
    $job = json_decode($row->payload, true);
    if ($row->queue !== 'ticket-delivery' || ! in_array($job['displayName'] ?? null, [SendTicketMail::class, RefreshTicketWorkspace::class], true)) {
        throw new RuntimeException('Unexpected pending job. Inspect the queue before starting the worker.');
    }
}

if ($mode === 'work') {
    // Windows has no PCNTL. Observe a per-process stop request between reservations.
    $stop = storage_path('framework/support-desk-worker-'.getmypid().'.stop');
    Queue::looping(function () use ($stop) {
        clearstatcache(true, $stop);
        if (is_file($stop)) {
            app('queue.worker')->shouldQuit = true;

            return false;
        }
    });
    exit($kernel->call('queue:work', ['connection' => 'ticket-delivery', '--queue' => 'ticket-delivery', '--sleep' => 1, '--timeout' => 20], new ConsoleOutput));
}
