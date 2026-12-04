<?php

namespace Tests\Feature;

use App\Enums\TicketContentVisibility;
use App\Actions\Admin\SaveCatalogEntry;
use App\Enums\AdminCatalog;
use App\Enums\TicketMessageType;
use App\Enums\TicketPriority;
use App\Enums\TicketVisibility;
use App\Jobs\SendTicketMail;
use App\Models\Category;
use App\Models\DepartmentSupportMembership;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Notifications\TicketInbox;
use App\Services\Tickets\TicketWorkflow;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class TicketNotificationTest extends TestCase
{
    use DatabaseTransactions;

    private TicketWorkflow $workflow;

    private Category $category;

    private User $requester;

    private User $lead;

    private User $agent;

    private User $reader;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('Origin', 'http://127.0.0.1:5173');
        config(['sanctum.stateful' => ['127.0.0.1:5173'], 'ticket_delivery.mail' => true]);
        $this->workflow = app(TicketWorkflow::class);
        $this->category = Category::factory()->create();
        [$this->requester, $this->lead, $this->agent, $this->reader] = User::factory()->count(4)->create();
        DepartmentSupportMembership::factory()->lead()->create(['user_id' => $this->lead->id, 'department_id' => $this->category->department_id]);
        DepartmentSupportMembership::factory()->create(['user_id' => $this->agent->id, 'department_id' => $this->category->department_id]);
        $this->ticket = $this->workflow->create($this->requester, $this->category->department_id, $this->category->id, 'Private history', 'Description', TicketVisibility::ORGANIZATION);
    }

    private function kinds(User $user): array
    {
        return app(TicketInbox::class)->visible($user)->get()->pluck('data.kind')->sort()->values()->all();
    }

    public function test_creation_and_compound_assignment_apply_independent_visibility_and_one_notice_per_person(): void
    {
        $this->assertSame(['CREATED'], $this->kinds($this->agent));
        $this->assertSame(['CREATED'], $this->kinds($this->lead));
        $this->assertSame([], $this->kinds($this->requester));
        $this->assertSame([], $this->kinds($this->reader));
        $this->workflow->assign($this->lead, $this->ticket, $this->agent->id);
        $this->assertSame(['ASSIGNED', 'CREATED'], $this->kinds($this->agent));
        $this->assertSame(['STATUS_CHANGED'], $this->kinds($this->requester));
        $this->assertSame(['CREATED'], $this->kinds($this->lead));
        $this->workflow->assign($this->lead, $this->ticket, $this->agent->id);
        $this->assertCount(2, $this->kinds($this->agent));
        $this->workflow->unassign($this->lead, $this->ticket);
        $this->assertSame(['CREATED', 'UNASSIGNED'], $this->kinds($this->agent));
    }

    public function test_read_api_is_scoped_paginated_and_idempotent(): void
    {
        $this->workflow->addMessage($this->requester, $this->ticket, 'Public question');
        $this->get('/api/notifications')->assertUnauthorized();
        $this->actingAs($this->agent);
        $url = '/api/notifications';
        $page = $this->get($url.'?per_page=1&status=unread')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 2)->json('data.0');
        $this->assertSame(['id', 'kind', 'ticket_public_id', 'created_at', 'read_at'], array_keys($page));
        $this->assertSame($this->ticket->public_id, $page['ticket_public_id']);
        $this->get($url.'/unread-count')->assertExactJson(['data' => ['unread_count' => 2]]);
        $this->patch($url.'/'.$page['id'].'/read')->assertNoContent();
        $first = $this->get($url.'?status=read')->assertJsonCount(1, 'data')->json('data.0.read_at');
        $this->travel(3)->seconds();
        $this->patch($url.'/'.$page['id'].'/read')->assertNoContent();
        $this->get($url.'?status=read')->assertJsonPath('data.0.read_at', $first);
        $this->patch($url.'/read-all')->assertNoContent();
        $this->patch($url.'/read-all')->assertNoContent();
        $this->get($url.'/unread-count')->assertJsonPath('data.unread_count', 0);
        $this->get($url.'?status=all')->assertUnprocessable();
        $this->actingAs($this->lead)->get($url.'/unread-count')->assertJsonPath('data.unread_count', 2);
        $missing = $this->patch($url.'/'.Str::uuid().'/read')->assertNotFound()->json();
        $this->patch($url.'/'.$page['id'].'/read')->assertNotFound()->assertExactJson($missing);
    }

    public function test_internal_changes_keep_public_chronology_and_inbox_stable_while_current_fields_remain_visible(): void
    {
        $url = '/api/tickets/'.$this->ticket->public_id;
        $before = $this->actingAs($this->reader)->get($url)->assertOk()->json('data');
        $this->travel(2)->minutes();
        $message = $this->workflow->addMessage($this->lead, $this->ticket, 'Private note', TicketMessageType::INTERNAL);
        $this->workflow->registerAttachment($this->lead, $this->ticket, TicketContentVisibility::PUBLIC, $message->id,
            ['storage_path' => Str::random(64), 'original_name' => 'sample.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 123]);
        $this->workflow->changePriority($this->lead, $this->ticket, TicketPriority::URGENT);
        $new = Category::factory()->create(['department_id' => $this->category->department_id]);
        $this->workflow->changeCategory($this->lead, $this->ticket, $new->id);
        $this->get($url)->assertOk()->assertJsonPath('data.priority', 'URGENT')->assertJsonPath('data.category.id', $new->id)
            ->assertJsonPath('data.last_activity_at', $before['last_activity_at'])->assertJsonPath('data.visible_attachments_count', 0);
        $this->get($url.'/activities')->assertJsonCount(1, 'data');
        $this->get($url.'/messages')->assertJsonCount(0, 'data');
        $this->assertSame([], $this->kinds($this->reader));
        $this->assertSame([], $this->kinds($this->requester));
        $this->assertContains('INTERNAL_ATTACHMENT', $this->kinds($this->agent));
        $this->assertContains('INTERNAL_NOTE', $this->kinds($this->agent));
        $this->assertSame(2, DB::table('jobs')->where('queue', 'ticket-delivery')->count());
    }

    public function test_transfer_revokes_old_team_inbox_marking_and_pending_mail_before_delivery(): void
    {
        $old = $this->agent->notifications()->sole();
        $target = Category::factory()->create();
        $this->workflow->transfer($this->lead, $this->ticket, $target->department_id, $target->id);
        $this->assertSame([], $this->kinds($this->agent));
        $this->actingAs($this->agent)->get('/api/notifications/unread-count')->assertJsonPath('data.unread_count', 0);
        $this->patch('/api/notifications/'.$old->id.'/read')->assertNotFound();
        $this->patch('/api/notifications/read-all')->assertNoContent();
        $this->assertNull($old->fresh()->read_at);
        (new SendTicketMail($this->agent->id, $old->id))->handle(app(TicketInbox::class));
        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());
        $this->assertSame(['DEPARTMENT_CHANGED'], $this->kinds($this->requester));
    }

    public function test_inactive_accounts_departments_and_memberships_cannot_receive_old_team_notices(): void
    {
        $this->category->department->update(['is_active' => false]);
        $this->assertSame([], $this->kinds($this->agent));
        $this->category->department->update(['is_active' => true]);
        $this->agent->supportMemberships()->update(['is_active' => false]);
        $this->assertSame([], $this->kinds($this->agent));
        $this->agent->supportMemberships()->update(['is_active' => true]);
        $this->assertSame(['CREATED'], $this->kinds($this->agent));
        $this->assertSame(1, $this->agent->notifications()->count());
        $this->lead->forceFill(['is_active' => false])->save();
        $this->assertSame([], $this->kinds($this->lead));
        $this->actingAs($this->lead)->get('/api/notifications')->assertForbidden();
    }

    public function test_rollback_removes_message_notifications_and_database_jobs_and_never_calls_transport(): void
    {
        $before = DB::table('jobs')->count();
        $notices = $this->lead->notifications()->count();
        DB::beginTransaction();
        $this->workflow->addMessage($this->requester, $this->ticket, 'Rollback');
        $this->assertSame($before + 2, DB::table('jobs')->count());
        $this->assertSame($notices + 1, $this->lead->notifications()->count());
        DB::rollBack();
        $this->assertSame($before, DB::table('jobs')->count());
        $this->assertSame($notices, $this->lead->notifications()->count());
        $this->assertSame(0, $this->ticket->messages()->count());
        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());
    }

    public function test_successful_mail_replay_is_suppressed_and_contains_only_generic_navigation(): void
    {
        $job = new SendTicketMail($this->agent->id, $this->agent->notifications()->sole()->id);
        $job->handle(app(TicketInbox::class));
        $job->handle(app(TicketInbox::class));
        $messages = Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $body = $messages->first()->getOriginalMessage()->getHtmlBody();
        $this->assertStringContainsString('/tickets/'.$this->ticket->public_id, $body);
        $this->assertStringNotContainsString('Private history', $body);
    }

    public static function incompatibleQueues(): array
    {
        return [
            'inline transport' => [['driver' => 'sync']],
            'second connection to the same database' => [['connection' => 'second']],
            'after outer commit' => [['after_commit' => true]],
        ];
    }

    #[DataProvider('incompatibleQueues')]
    public function test_incompatible_queue_rolls_back_the_whole_operation(array $overrides): void
    {
        config(['database.connections.second' => config('database.connections.pgsql'),
            'queue.connections.ticket-delivery' => array_replace(config('queue.connections.ticket-delivery'), $overrides)]);
        app()->forgetInstance('queue');
        Queue::clearResolvedInstance('queue');
        $jobs = DB::table('jobs')->count();
        $notices = DatabaseNotification::count();
        try {
            $this->workflow->addMessage($this->requester, $this->ticket, 'Must roll back');
            $this->fail('The queue was accepted.');
        } catch (\LogicException $exception) {
            $this->assertStringContainsString('Ticket', $exception->getMessage());
        }
        $this->assertSame(0, $this->ticket->messages()->count());
        $this->assertSame($notices, DatabaseNotification::count());
        $this->assertSame($jobs, DB::table('jobs')->count());
        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());
    }

    public function test_cancelled_notice_rolls_back_the_domain_write(): void
    {
        DatabaseNotification::creating(fn () => false);
        $jobs = DB::table('jobs')->count();
        try {
            $this->workflow->addMessage($this->requester, $this->ticket, 'Uncommitted');
            $this->fail('A cancelled notice was accepted.');
        } catch (\LogicException $exception) {
            $this->assertSame('Ticket notification write was cancelled.', $exception->getMessage());
        }
        $this->assertSame(0, $this->ticket->messages()->count());
        $this->assertSame($jobs, DB::table('jobs')->count());
    }

    public function test_close_reopen_public_attachment_and_responsible_fallback(): void
    {
        $admin = User::factory()->admin()->create();
        $this->workflow->assign($this->lead, $this->ticket, $this->agent->id);
        $this->workflow->addMessage($this->requester, $this->ticket, 'For the assignee');
        $this->assertContains('PUBLIC_REPLY', $this->kinds($this->agent));
        $this->assertNotContains('PUBLIC_REPLY', $this->kinds($this->lead));
        $this->workflow->registerAttachment($this->agent, $this->ticket, TicketContentVisibility::PUBLIC, null,
            ['storage_path' => Str::random(64), 'original_name' => 'public.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 28]);
        $this->workflow->close($admin, $this->ticket, 'Resolution');
        $this->assertContains('PUBLIC_ATTACHMENT', $this->kinds($this->requester));
        $this->assertContains('CLOSED', $this->kinds($this->requester));
        $this->assertContains('CLOSED', $this->kinds($this->agent));
        $this->agent->supportMemberships()->update(['is_active' => false]);
        $this->workflow->reopen($this->requester, $this->ticket, 'Still needed');
        $this->assertContains('REOPENED', $this->kinds($this->lead));
        $this->assertSame([], $this->kinds($this->agent));
        $this->assertSame([], $this->kinds($admin));
    }

    public function test_private_channel_authorization_requires_active_session_correct_origin_and_own_channel(): void
    {
        config(['ticket_delivery.realtime' => true, 'broadcasting.connections.reverb.app_id' => 'test',
            'broadcasting.connections.reverb.key' => 'test-key', 'broadcasting.connections.reverb.secret' => Str::random(32)]);
        $url = '/api/broadcasting/auth';
        $this->postJson($url, [])->assertUnauthorized();
        $channel = $this->actingAs($this->reader)->get('/api/realtime/channel')->assertOk()->json('data.channel');
        $this->withCredentials()->withCookie(config('session.cookie'), app('session.store')->getId());
        $payload = ['socket_id' => '123.456', 'channel_name' => 'private-'.$channel];
        $this->postJson($url, $payload)->assertOk()->assertJsonStructure(['auth']);
        $this->actingAs($this->agent)->postJson($url, $payload)->assertForbidden();
        $this->actingAs($this->reader)->withHeader('Origin', 'http://127.0.0.1:8888');
        config(['sanctum.stateful' => ['127.0.0.1:8888', '127.0.0.1:5173']]);
        $this->postJson($url, $payload)->assertForbidden();
        $this->reader->forceFill(['is_active' => false])->save();
        $this->withHeader('Origin', 'http://127.0.0.1:5173')->postJson($url, $payload)->assertForbidden();
    }

    public function test_membership_revocation_hides_retained_notices_and_skips_pending_mail(): void
    {
        $admin = User::factory()->admin()->create();
        $member = $this->agent->supportMemberships()->sole();
        $notice = $this->agent->notifications()->sole();
        $action = app(SaveCatalogEntry::class);
        $action->execute($admin, AdminCatalog::Memberships, $member->id, ['is_active' => false]);
        $this->assertSame([], $this->kinds($this->agent));
        (new SendTicketMail($this->agent->id, $notice->id))->handle(app(TicketInbox::class));
        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());
        $action->execute($admin, AdminCatalog::Memberships, $member->id, ['is_active' => true]);
        $this->assertSame(['CREATED'], $this->kinds($this->agent));
        $this->assertSame($notice->id, $this->agent->notifications()->sole()->id);
    }

    public function test_rejected_operation_cannot_leave_notices_or_jobs(): void
    {
        $jobs = DB::table('jobs')->count();
        $notices = DB::table('notifications')->count();
        $this->actingAs($this->reader)->postJson('/api/tickets/'.$this->ticket->public_id.'/messages',
            ['body' => 'Denied', 'type' => 'INTERNAL'])->assertForbidden();
        $this->assertSame($notices, DB::table('notifications')->count());
        $this->assertSame($jobs, DB::table('jobs')->count());
        $this->assertSame(0, $this->ticket->messages()->count());
    }

    public function test_reassignment_revokes_private_ticket_and_old_assignment_notice(): void
    {
        $private = $this->workflow->create($this->requester, $this->category->department_id, $this->category->id, 'Private incident', 'Details');
        $this->workflow->assign($this->lead, $private, $this->agent->id);
        $notice = $this->agent->notifications()->get()->firstWhere('data.kind', 'ASSIGNED');
        $this->assertNotNull($notice);
        $this->workflow->assign($this->lead, $private, $this->lead->id);
        $this->actingAs($this->agent)->get('/api/tickets/'.$private->public_id)->assertNotFound();
        $this->patch('/api/notifications/'.$notice->id.'/read')->assertNotFound();
        $this->assertSame(['CREATED'], $this->kinds($this->agent));
        (new SendTicketMail($this->agent->id, $notice->id))->handle(app(TicketInbox::class));
        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());
    }

    public function test_tied_timestamps_use_uuid_order_across_pages(): void
    {
        $this->travel(1)->minute();
        $this->freezeTime();
        foreach (['First', 'Second'] as $body) {
            $this->workflow->addMessage($this->requester, $this->ticket, $body);
        }
        $ids = $this->agent->notifications()->get()->where('data.kind', 'PUBLIC_REPLY')->pluck('id')->sortDesc()->values();
        $this->assertCount(2, $ids);
        $this->actingAs($this->agent);
        foreach ($ids as $index => $id) {
            $this->get('/api/notifications?per_page=1&page='.($index + 1))->assertOk()->assertJsonPath('data.0.id', $id);
        }
    }

    public function test_attachment_notice_requires_current_access_to_both_attachment_and_history(): void
    {
        $this->workflow->registerAttachment($this->lead, $this->ticket, TicketContentVisibility::PUBLIC, null,
            ['storage_path' => Str::random(64), 'original_name' => 'file.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 28]);
        $notice = $this->requester->notifications()->sole();
        $this->assertSame(['PUBLIC_ATTACHMENT'], $this->kinds($this->requester));
        $this->ticket->activities()->where('type', 'ATTACHMENT_ADDED')->update(['visibility' => 'SUPPORT']);
        $this->assertSame([], $this->kinds($this->requester));
        $this->actingAs($this->requester)->patch('/api/notifications/'.$notice->id.'/read')->assertNotFound();
    }
}
