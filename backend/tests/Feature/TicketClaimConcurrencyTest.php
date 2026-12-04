<?php

namespace Tests\Feature;

use App\Actions\Tickets\ClaimTicket;
use App\Actions\Tickets\CreateTicket;
use App\Enums\TicketActivityType;
use App\Enums\TicketStatus;
use App\Models\Category;
use App\Models\Department;
use App\Models\DepartmentSupportMembership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class TicketClaimConcurrencyTest extends TestCase
{
    public function test_second_claim_waits_for_commit_then_loses_authorization(): void
    {
        // Both writers need to see the same committed OPEN fixture.
        [$department, $category, $requester, $first, $second, $ticket] = DB::transaction(function () {
            $department = Department::factory()->create();
            $category = Category::factory()->create(['department_id' => $department->id]);
            [$requester, $first, $second] = User::factory()->count(3)->create(['department_id' => $department->id]);
            foreach ([$first, $second] as $agent) {
                DepartmentSupportMembership::factory()->create(['department_id' => $department->id, 'user_id' => $agent->id]);
            }
            $ticket = app(CreateTicket::class)->execute($requester, $department->id, $category->id, 'Concurrent claim', 'Two eligible agents.');

            return [$department, $category, $requester, $first, $second, $ticket];
        });

        $worker = new Process([PHP_BINARY, 'tests/Fixtures/claim_ticket.php', $second->id, $ticket->id], base_path());
        try {
            DB::beginTransaction();
            app(ClaimTicket::class)->execute($first, $ticket);
            $winnerPid = DB::selectOne('SELECT pg_backend_pid() AS pid')->pid;
            $worker->start();
            $blocked = false;
            $deadline = microtime(true) + 15;
            while ($worker->isRunning() && microtime(true) < $deadline) {
                $pid = trim($worker->getOutput());
                if (ctype_digit($pid)) {
                    $blocked = DB::selectOne('SELECT ?::integer = ANY(pg_blocking_pids(?::integer)) AS blocked', [$winnerPid, $pid])->blocked;
                    if ($blocked) {
                        break;
                    }
                }
                usleep(20000);
            }
            $this->assertTrue($blocked, 'PostgreSQL must report that the first writer blocks the second claim.');
            DB::commit();
            $this->assertSame(0, $worker->wait());
            $this->assertSame([$pid, 'denied'], preg_split('/\R/', trim($worker->getOutput())));
            $ticket->refresh();
            $this->assertEquals($first->id, $ticket->assigned_to_id);
            $this->assertSame(TicketStatus::RECEIVED, $ticket->status);
            $this->assertEquals([$first->id], $ticket->activities()->where('type', TicketActivityType::ASSIGNED)->pluck('actor_id')->all());
            $this->assertSame(3, $ticket->activities()->count());
        } finally {
            // Release our row lock before waiting for a worker on the failure path.
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            try {
                if ($worker->isRunning()) {
                    $worker->wait();
                }
            } finally {
                $worker->stop(0);
                DB::transaction(function () use ($ticket, $category, $requester, $first, $second, $department): void {
                    foreach ([$requester, $first, $second] as $user) {
                        $user->notifications()->delete();
                    }
                    $ticket->activities()->delete();
                    $ticket->delete();
                    $category->delete();
                    User::destroy([$requester->id, $first->id, $second->id]);
                    $department->delete();
                });
            }
        }
    }
}
