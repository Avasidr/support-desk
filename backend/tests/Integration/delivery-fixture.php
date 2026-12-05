<?php

use App\Enums\SupportRole;
use App\Models\Category;
use App\Models\DepartmentSupportMembership;
use App\Models\User;
use App\Services\Tickets\TicketWorkflow;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// This executable is only for the disposable cluster created by delivery.mjs.
$identity = DB::selectOne("SELECT current_user AS role, session_user AS login, current_database() AS db,
    shobj_description(oid, 'pg_database') AS marker FROM pg_database WHERE datname=current_database()", [], false);
if (! preg_match('/^desk-drill-[a-f0-9]{16}$/D', getenv('DESK_DRILL') ?: '') || $identity->marker !== getenv('DESK_DRILL')
    || $identity->db !== 'support_desk' || $identity->role !== $identity->login || config('database.connections.pgsql.port') == 5432) {
    throw new RuntimeException('Expected a marked disposable database.');
}

$mode = $argv[1];
if ($mode === 'preflight') {
    if ($app->configurationIsCached() || $identity->role !== getenv('DB_USERNAME') || ! in_array($identity->role, ['support_desk_owner', 'support_desk_app'], true)) {
        throw new RuntimeException('Unexpected effective writer for this drill.');
    }
    echo $identity->role;
    exit;
}
if ($mode === 'deactivate-next' && $identity->role === 'support_desk_owner') {
    User::where('email', 'next@drill.invalid')->sole()->forceFill(['is_active' => false])->saveOrFail();
    exit;
}
if ($mode === 'dashboard-admin' && $identity->role === 'support_desk_owner') {
    User::factory()->admin()->create(['email' => 'admin@drill.invalid', 'password' => getenv('DRILL_USER_PASSWORD')]);
    exit;
}
if ($mode === 'frontend-fixtures' && $identity->role === 'support_desk_owner') {
    $roots = Category::query()->whereNull('parent_id')->orderBy('id')->get();
    if ($roots->count() !== 2) {
        throw new RuntimeException('Expected two root categories for the browser drill.');
    }
    $roots[0]->update(['default_priority' => 'HIGH']);
    $child = Category::factory()->childOf($roots[0])->create(['name' => 'Browser child category', 'default_priority' => null]);
    $agent = User::factory()->create(['email' => 'agent@drill.invalid', 'password' => getenv('DRILL_USER_PASSWORD')]);
    DepartmentSupportMembership::factory()->create([
        'user_id' => $agent->id, 'department_id' => $roots[1]->department_id, 'role' => SupportRole::AGENT,
    ]);
    echo $child->id;
    exit;
}
if ($mode === 'fixtures' && $identity->role === 'support_desk_owner') {
    $source = Category::factory()->create();
    $target = Category::factory()->create();
    foreach (['requester', 'lead', 'next', 'reader'] as $name) {
        $user = User::factory()->create(['email' => $name.'@drill.invalid', 'password' => getenv('DRILL_USER_PASSWORD')]);
        if (in_array($name, ['lead', 'next'], true)) {
            DepartmentSupportMembership::factory()->lead()->create(['user_id' => $user->id,
                'department_id' => ($name === 'lead' ? $source : $target)->department_id]);
        }
    }
    echo json_encode(['source' => [$source->department_id, $source->id], 'target' => [$target->department_id, $target->id]]);
    exit;
}
if ($identity->role !== 'support_desk_app') {
    throw new RuntimeException('Expected the restricted APP login.');
}
if ($mode === 'atomic') {
    $requester = User::where('email', 'requester@drill.invalid')->sole();
    $category = Category::orderBy('id')->firstOrFail();
    DB::beginTransaction();
    app(TicketWorkflow::class)->create($requester, $category->department_id, $category->id, 'Atomic delivery probe', 'Only in this drill');
    $count = DB::table('jobs')->count();
    // One SMTP job and one workspace refresh per authorized online user (requester and lead).
    if ($count !== 3 || DB::table('notifications')->count() !== 1) {
        throw new RuntimeException('Expected uncommitted delivery rows on the writer.');
    }
    // A real worker on another connection must exit without reserving any of these rows.
    (new Process([PHP_BINARY, 'artisan', 'queue:work', 'ticket-delivery', '--stop-when-empty', '--sleep=0'], base_path()))->mustRun();
    if (DB::table('jobs')->count() !== $count || DB::table('jobs')->whereNotNull('reserved_at')->exists()) {
        throw new RuntimeException('Worker saw an uncommitted job.');
    }
    DB::rollBack();
    foreach (['tickets', 'notifications', 'jobs'] as $table) {
        if (DB::table($table)->exists()) {
            throw new RuntimeException('Rollback left rows in '.$table);
        }
    }
    echo "Atomic rollback and independent worker verified\n";
} elseif ($mode === 'counters') {
    echo json_encode(['jobs' => DB::table('jobs')->count(), 'failed' => DB::table('failed_jobs')->pluck('uuid'),
        'tickets' => DB::table('tickets')->count(), 'notices' => DB::table('notifications')->count()]);
} elseif ($mode === 'advance-retries') {
    // Advance only this drill's delayed jobs to exercise exhaustion without waiting for wall-clock backoff.
    DB::table('jobs')->where('queue', 'ticket-delivery')->whereNull('reserved_at')->update(['available_at' => time()]);
} elseif ($mode === 'expire-reader') {
    $reader = User::where('email', 'reader@drill.invalid')->sole();
    if (DB::table('sessions')->where('user_id', $reader->id)->update(['last_activity' => 1]) !== 1) {
        throw new RuntimeException('Expected one remaining reader session.');
    }
} elseif ($mode === 'failure-diagnostics') {
    foreach (DB::table('failed_jobs')->pluck('exception') as $exception) {
        if (str_contains($exception, 'auth_signature') || str_contains($exception, '@drill.invalid')
            || str_contains($exception, config('broadcasting.connections.reverb.key'))) {
            throw new RuntimeException('Unexpected transport data in failure diagnostics.');
        }
    }
    echo 'redacted';
} else {
    throw new RuntimeException('Unknown drill command.');
}
