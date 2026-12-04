<?php

namespace Tests\Feature;

use App\Actions\Tickets\TransferTicket;
use App\Actions\Tickets\UploadTicketAttachment;
use App\Enums\TicketContentVisibility;
use App\Http\Requests\Tickets\UploadAttachmentRequest;
use App\Models\Category;
use App\Models\DepartmentSupportMembership;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\TicketAttachment;
use App\Models\TicketMessage;
use App\Models\User;
use App\Services\Attachments\AttachmentFormat;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

final class TicketAttachmentTest extends TestCase
{
    use DatabaseTransactions;

    private Ticket $ticket;

    private User $requester;

    private User $reader;

    private User $agent;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('attachments');
        config(['sanctum.stateful' => ['127.0.0.1:5173']]);
        $this->withHeader('Origin', 'http://127.0.0.1:5173');
        $this->ticket = Ticket::factory()->create(['visibility' => 'ORGANIZATION']);
        $this->requester = $this->ticket->requester;
        $this->reader = User::factory()->create();
        $this->agent = User::factory()->create();
        DepartmentSupportMembership::factory()->create(['user_id' => $this->agent->id, 'department_id' => $this->ticket->destination_department_id]);
        $this->url = '/api/tickets/'.$this->ticket->public_id;
    }

    private function upload(User $actor, array $fields = []): TestResponse
    {
        return $this->actingAs($actor)->post($this->url.'/attachments', $fields + [
            'file' => UploadedFile::fake()->createWithContent('Résumé.txt', 'Private attachment bytes'),
        ], ['Content-Type' => 'multipart/form-data']);
    }

    public function test_public_uploads_download_headers_counts_and_name_collisions(): void
    {
        $message = TicketMessage::factory()->create(['ticket_id' => $this->ticket->id]);
        $this->upload($this->requester)->assertCreated()->assertJsonMissingPath('data.storage_path')->assertJsonMissingPath('data.disk');
        $second = $this->upload($this->requester, ['message_id' => $message->id])->assertCreated()
            ->assertJsonPath('data.message_id', $message->id)->assertJsonPath('data.mime_type', 'text/plain')->json('data.id');
        $items = $this->ticket->attachments()->get();
        self::assertCount(2, $items->pluck('storage_path')->unique());
        self::assertCount(2, Storage::disk('attachments')->allFiles());
        $this->actingAs($this->reader)->get($this->url.'/attachments?per_page=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 2);
        $this->get($this->url)->assertOk()->assertJsonPath('data.visible_attachments_count', 2)->assertJsonPath('data.actions.attach', false);
        $this->get($this->url.'/messages')->assertOk()->assertJsonPath('data.0.visible_attachments_count', 1);
        $this->get($this->url.'/activities')->assertOk()->assertJsonPath('data.1.metadata.attachment_id', $second);
        $download = $this->get($this->url."/attachments/$second/download")->assertOk()
            ->assertDownload('Resume.txt')->assertHeader('Content-Type', 'application/octet-stream')->assertHeader('X-Content-Type-Options', 'nosniff');
        self::assertStringContainsString("filename*=utf-8''R%C3%A9sum%C3%A9.txt", $download->headers->get('Content-Disposition'));
        self::assertStringContainsString('no-store', $download->headers->get('Cache-Control'));
        self::assertSame('Private attachment bytes', $download->streamedContent());
    }

    public function test_internal_activity_never_changes_reader_history_counts_or_order(): void
    {
        Ticket::factory()->create(['visibility' => 'ORGANIZATION']);
        $internal = TicketMessage::factory()->create(['ticket_id' => $this->ticket->id, 'type' => 'INTERNAL']);
        $public = TicketMessage::factory()->create(['ticket_id' => $this->ticket->id]);
        $paths = [$this->url, '/api/tickets', $this->url.'/messages', $this->url.'/activities', $this->url.'/attachments'];
        $this->actingAs($this->reader);
        foreach ($paths as $path) {
            $before[$path] = $this->get($path)->assertOk()->json();
        }
        $this->travel(2)->minutes();
        $id = $this->upload($this->agent, ['message_id' => $internal->id, 'visibility' => 'PUBLIC'])
            ->assertCreated()->assertJsonPath('data.visibility', 'SUPPORT')->json('data.id');
        $this->upload($this->agent, ['message_id' => $public->id, 'visibility' => 'SUPPORT'])->assertCreated();
        $this->actingAs($this->reader);
        foreach ($paths as $path) {
            $this->get($path)->assertOk()->assertExactJson($before[$path]);
        }
        $missing = $this->get($this->url.'/attachments/5a575c32-6182-4372-9dd4-74ba57858ab8/download')->assertNotFound()->json();
        $this->get($this->url."/attachments/$id/download")->assertNotFound()->assertExactJson($missing);
        $this->actingAs($this->agent)->get($this->url."/attachments/$id/download")->assertOk();
    }

    public function test_scope_closed_tickets_and_permissions(): void
    {
        $foreign = TicketMessage::factory()->create();
        $internal = TicketMessage::factory()->create(['ticket_id' => $this->ticket->id, 'type' => 'INTERNAL']);
        $this->upload($this->reader)->assertForbidden();
        $this->upload($this->requester, ['visibility' => 'SUPPORT'])->assertForbidden();
        $this->upload($this->requester, ['message_id' => $internal->id])->assertNotFound();
        $this->upload($this->agent, ['message_id' => $foreign->id])->assertNotFound();
        $lead = User::factory()->create();
        DepartmentSupportMembership::factory()->lead()->create(['user_id' => $lead->id, 'department_id' => $this->ticket->destination_department_id]);
        $this->ticket->forceFill(['assigned_to_id' => $lead->id])->save();
        $this->upload($this->agent)->assertForbidden();
        foreach ([$lead, User::factory()->admin()->create()] as $manager) {
            $this->upload($manager, ['visibility' => 'SUPPORT'])->assertCreated();
        }
        $this->actingAs($lead)->postJson($this->url.'/close', ['resolution' => 'Resolved'])->assertNoContent();
        $this->upload($lead)->assertStatus(409);
        $this->assertCount(2, Storage::disk('attachments')->allFiles());
    }

    public function test_transfer_recalculates_access_to_earlier_files(): void
    {
        $id = $this->upload($this->agent, ['visibility' => 'SUPPORT'])->assertCreated()->json('data.id');
        $next = Category::factory()->create();
        $nextAgent = User::factory()->create();
        DepartmentSupportMembership::factory()->create(['user_id' => $nextAgent->id, 'department_id' => $next->department_id]);
        app(TransferTicket::class)->execute(User::factory()->admin()->create(), $this->ticket, $next->department_id, $next->id);
        $this->actingAs($this->agent)->get($this->url."/attachments/$id/download")->assertNotFound();
        $this->get($this->url.'/attachments')->assertJsonPath('meta.total', 0);
        $this->actingAs($nextAgent)->get($this->url."/attachments/$id/download")->assertOk();
    }

    public function test_ticket_scope_applies_to_downloads_and_database_message_references(): void
    {
        $id = $this->upload($this->requester)->assertCreated()->json('data.id');
        $foreign = TicketMessage::factory()->create();
        $this->actingAs(User::factory()->admin()->create())
            ->get('/api/tickets/'.$foreign->ticket->public_id."/attachments/$id/download")->assertNotFound();
        try {
            DB::transaction(fn () => $this->ticket->attachments()->update(['message_id' => $foreign->id]));
            self::fail('PostgreSQL accepted a cross-ticket message.');
        } catch (QueryException $error) {
            self::assertSame('23503', $error->getCode());
        }
        self::assertNull($this->ticket->attachments()->sole()->message_id);
    }

    public function test_permission_is_checked_again_after_disk_write(): void
    {
        $real = Storage::disk('attachments');
        $disk = \Mockery::mock($real);
        $disk->shouldReceive('putFileAs')->once()->andReturnUsing(function (...$args) use ($real) {
            $path = $real->putFileAs(...$args);
            $this->ticket->forceFill(['assigned_to_id' => $this->requester->id])->save();

            return $path;
        });
        Storage::set('attachments', $disk);
        $this->upload($this->agent, ['visibility' => 'SUPPORT'])->assertForbidden();
        self::assertSame([], $real->allFiles());
        self::assertSame(0, $this->ticket->attachments()->count());
    }

    public function test_multipart_limits_and_rate(): void
    {
        $bytes = str_pad("Ticket processing log\n", AttachmentFormat::MAX_BYTES, "2026-12-03 File accepted\n");
        $this->upload($this->requester, ['file' => UploadedFile::fake()->createWithContent('max.log', $bytes)])->assertCreated()->assertJsonPath('data.size_bytes', AttachmentFormat::MAX_BYTES);
        $this->upload($this->requester, ['file' => UploadedFile::fake()->createWithContent('big.log', $bytes.'x')])->assertUnprocessable();
        $this->actingAs($this->requester)->postJson($this->url.'/attachments', ['file' => 'abc'])->assertStatus(415);
        $this->upload($this->requester, ['extra' => UploadedFile::fake()->createWithContent('extra.txt', 'text')])->assertUnprocessable();
        for ($i = 4; $i < 10; $i++) {
            $this->upload($this->requester)->assertCreated();
        }
        $this->upload($this->requester)->assertTooManyRequests();
    }

    public function test_php_parser_rejection_discards_the_surviving_file(): void
    {
        $this->app->resolving(UploadAttachmentRequest::class, function ($request) {
            $request->attributes->set('multipart_rejected', true);
        });
        $this->upload($this->requester)->assertUnprocessable()->assertJsonValidationErrors('file');
        self::assertSame(0, $this->ticket->attachments()->count());
        self::assertSame([], Storage::disk('attachments')->allFiles());
    }

    public function test_reconciliation_of_an_empty_installation_does_not_create_storage(): void
    {
        $root = sys_get_temp_dir().'/sd-test-'.bin2hex(random_bytes(12));
        config(['filesystems.disks.attachments.root' => $root]);
        Storage::forgetDisk('attachments');
        $this->artisan('attachments:reconcile')->assertSuccessful();
        self::assertDirectoryDoesNotExist($root);
    }

    public function test_reconciliation_preserves_an_upload_awaiting_registration(): void
    {
        $real = Storage::disk('attachments');
        $disk = \Mockery::mock($real);
        $disk->shouldReceive('putFileAs')->once()->andReturnUsing(function (...$args) use ($real) {
            $path = $real->putFileAs(...$args);
            $this->artisan('attachments:reconcile')
                ->expectsOutput('Unreferenced file '.json_encode($path))->assertFailed();
            $real->assertExists($path);

            return $path;
        });
        Storage::set('attachments', $disk);
        $this->upload($this->requester)->assertCreated();
        $this->artisan('attachments:reconcile')->assertSuccessful();
    }

    public static function failingWrites(): array
    {
        return [[TicketAttachment::class], [TicketActivity::class]];
    }

    #[DataProvider('failingWrites')]
    public function test_database_failure_compensates_file(string $model): void
    {
        $model::creating(static fn () => throw new RuntimeException('Simulated failure'));
        $this->upload($this->requester)->assertInternalServerError();
        self::assertSame([], Storage::disk('attachments')->allFiles());
        self::assertSame(0, $this->ticket->attachments()->count());
        self::assertSame(0, $this->ticket->activities()->count());
    }

    public function test_storage_failure_leaves_no_sql_or_partial_file(): void
    {
        $disk = \Mockery::mock(Storage::disk('attachments'));
        $disk->shouldReceive('putFileAs')->once()->andReturn(false);
        Storage::set('attachments', $disk);
        $this->upload($this->requester)->assertInternalServerError();
        self::assertSame([], $disk->allFiles());
        self::assertSame(0, $this->ticket->attachments()->count());
        self::assertSame(0, $this->ticket->activities()->count());
    }

    public function test_outer_rollback_and_read_only_reconciliation(): void
    {
        DB::beginTransaction();
        try {
            app(UploadTicketAttachment::class)->execute($this->requester, $this->ticket,
                UploadedFile::fake()->createWithContent('report.txt', 'test data'), TicketContentVisibility::PUBLIC);
        } finally {
            DB::rollBack();
        }
        $disk = Storage::disk('attachments');
        self::assertSame([], $disk->allFiles());
        $this->upload($this->requester)->assertCreated();
        $this->artisan('attachments:reconcile')->assertSuccessful();
        $item = $this->ticket->attachments()->sole();
        $disk->put($item->storage_path, 'short');
        $this->artisan('attachments:reconcile')->expectsOutput("Size mismatch for attachment {$item->id}")->assertFailed();
        $disk->delete($item->storage_path);
        $disk->put('unregistered', 'keep');
        $this->get($this->url."/attachments/{$item->public_id}/download")->assertNotFound();
        $this->artisan('attachments:reconcile')->expectsOutput("Missing file for attachment {$item->id}")
            ->expectsOutput('Unreferenced file "unregistered"')->assertFailed();
        $disk->assertExists('unregistered');
        self::assertSame(1, $this->ticket->attachments()->count());
    }
}
