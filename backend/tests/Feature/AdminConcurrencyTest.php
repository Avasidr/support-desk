<?php

namespace Tests\Feature;

use App\Actions\Admin\SaveCatalogEntry;
use App\Enums\AdminCatalog;
use App\Models\Category;
use App\Models\Department;
use App\Models\DepartmentSupportMembership;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class AdminConcurrencyTest extends TestCase
{
    private function race(array $args, \Closure $first, string $expected): void
    {
        $worker = new Process([PHP_BINARY, 'tests/Fixtures/admin_race.php', ...array_map('strval', $args)], base_path());
        try {
            DB::beginTransaction();
            $first();
            $pid = DB::scalar('SELECT pg_backend_pid()');
            $worker->start();
            $blocked = false;
            $deadline = microtime(true) + 10;
            while ($worker->isRunning() && microtime(true) < $deadline) {
                $other = trim($worker->getOutput());
                if (ctype_digit($other) && DB::scalar('SELECT ?::int = ANY(pg_blocking_pids(?::int))', [$pid, $other])) {
                    $blocked = true;
                    break;
                }
                usleep(20000);
            }
            $this->assertTrue($blocked, 'Independent PostgreSQL writer must wait for the pending mutation.');
            DB::commit();
            $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
            $this->assertSame([$other, $expected], preg_split('/\R/', trim($worker->getOutput())));
        } finally {
            if (DB::transactionLevel()) {
                DB::rollBack();
            }
            $worker->stop();
        }
    }

    public function test_contending_admins_memberships_and_categories_revalidate_after_commit(): void
    {
        $dept = Department::factory()->create();
        [$a, $b] = User::factory()->admin()->count(2)->create(['department_id' => $dept->id]);
        $agent = User::factory()->create(['department_id' => $dept->id]);
        [$x, $y] = Category::factory()->count(2)->create(['department_id' => $dept->id]);
        $member = DepartmentSupportMembership::factory()->create(['department_id' => $dept->id, 'user_id' => $agent->id]);
        $ticket = Ticket::factory()->create(['requester_id' => $a->id, 'requester_department_id' => $dept->id,
            'category_id' => $x->id, 'destination_department_id' => $dept->id]);
        $action = app(SaveCatalogEntry::class);
        try {
            $this->race(['demote', $b->id, 0, 0], fn () => $action->execute($a, AdminCatalog::Users, $a->id, ['role' => 'USER']), '409');
            $this->race(['parent', $b->id, $y->id, $x->id], fn () => $action->execute($b, AdminCatalog::Categories, $x->id, ['parent_id' => $y->id]), 'invalid');
            $this->race(['claim', $agent->id, $ticket->id, 0], fn () => $action->execute($b, AdminCatalog::Memberships, $member->id, ['is_active' => false]), 'denied');
            $this->assertNull($ticket->refresh()->assigned_to_id);
        } finally {
            DB::transaction(function () use ($a, $b, $agent, $ticket, $member, $x, $y, $dept) {
                DB::table('administrative_operations')->whereIn('actor_id', [$a->id, $b->id])->delete();
                $ticket->delete();
                $member->delete();
                $x->delete();
                $y->delete();
                User::destroy([$a->id, $b->id, $agent->id]);
                $dept->delete();
            });
        }
    }
}
