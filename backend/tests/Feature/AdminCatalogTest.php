<?php

namespace Tests\Feature;

use App\Actions\Admin\SaveCatalogEntry;
use App\Enums\AdminCatalog;
use App\Models\Category;
use App\Models\Department;
use App\Models\DepartmentSupportMembership;
use App\Models\User;
use App\Services\Authorization\TicketAccess;
use App\Services\Tickets\TicketWorkflow;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class AdminCatalogTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('Origin', 'http://127.0.0.1:5173');
        config(['sanctum.stateful' => ['127.0.0.1:5173']]);
    }

    public function test_only_active_global_admins_can_read_catalogs(): void
    {
        $lead = DepartmentSupportMembership::factory()->lead()->create()->user;
        $inactive = User::factory()->admin()->inactive()->create();
        foreach (['users', 'departments', 'memberships', 'categories'] as $catalog) {
            $url = '/api/admin/'.$catalog;
            $this->actingAs($lead)->get($url)->assertForbidden();
            $this->actingAs($inactive)->get($url.'/1')->assertForbidden();
        }
    }

    public function test_user_search_filters_before_pagination_and_returns_only_public_admin_fields(): void
    {
        $admin = User::factory()->admin()->create();
        $person = User::factory()->create(['name' => 'AdminSearch%Literal']);
        User::factory()->create(['name' => 'AdminSearchAnyLiteral']);
        $this->actingAs($admin)->get('/api/admin/users?q=adminsearch%25&role=USER&per_page=1')
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $person->id)
            ->assertJsonMissingPath('data.0.password')->assertJsonMissingPath('data.0.remember_token');
        $this->get('/api/admin/users/'.$person->id)->assertOk()->assertJsonMissingPath('data.password');
        $this->deleteJson('/api/admin/users/'.$person->id)->assertMethodNotAllowed();
        $this->get('/api/admin/users?per_page=101')->assertUnprocessable();
    }

    public function test_department_hierarchy_and_support_members_can_be_browsed(): void
    {
        $admin = User::factory()->admin()->create();
        $root = Category::factory()->create();
        $child = Category::factory()->create(['department_id' => $root->department_id, 'parent_id' => $root->id]);
        $membership = DepartmentSupportMembership::factory()->create(['department_id' => $root->department_id]);
        $this->actingAs($admin)->get('/api/admin/categories?department_id='.$root->department_id.'&parent_id='.$root->id)
            ->assertOk()->assertJsonPath('data.0.id', $child->id)->assertJsonCount(1, 'data');
        $this->get('/api/admin/memberships?department_id='.$root->department_id.'&user_id='.$membership->user_id)
            ->assertOk()->assertJsonPath('data.0.id', $membership->id);
        $this->get('/api/admin/categories')->assertUnprocessable();
    }

    public function test_immediate_suspensions_preserve_assignment_origin_priority_and_history(): void
    {
        $admin = User::factory()->admin()->create();
        $requester = User::factory()->create();
        $member = DepartmentSupportMembership::factory()->create();
        $agent = $member->user;
        $department = $member->department;
        $category = Category::factory()->create(['department_id' => $department->id]);
        $ticket = app(TicketWorkflow::class)->create($requester, $department->id, $category->id, 'Example ticket', 'History');
        app(TicketWorkflow::class)->assign($admin, $ticket, $agent->id);
        $original = $ticket->refresh()->getAttributes();
        $events = $ticket->activities()->count();
        $this->actingAs($admin);
        foreach (['users/'.$agent->id, 'memberships/'.$member->id, 'departments/'.$department->id] as $path) {
            $this->patchJson('/api/admin/'.$path, ['is_active' => false])->assertOk();
            $this->assertFalse(app(TicketAccess::class)->canManage($agent->fresh(), $ticket));
            $this->assertEquals($original, $ticket->refresh()->getAttributes());
            $this->patchJson('/api/admin/'.$path, ['is_active' => true])->assertOk();
            $this->assertTrue(app(TicketAccess::class)->canManage($agent->fresh(), $ticket));
        }
        $this->patchJson('/api/admin/users/'.$requester->id, ['department_id' => Department::factory()->create()->id])->assertOk();
        $this->patchJson('/api/admin/categories/'.$category->id, ['is_active' => false, 'default_priority' => 'URGENT'])->assertOk();
        $this->assertEquals($original, $ticket->refresh()->getAttributes());
        $this->assertSame($events, $ticket->activities()->count());
    }

    public function test_password_reset_revokes_account_sessions_and_audits_without_credentials(): void
    {
        $admin = User::factory()->admin()->create();
        $person = User::factory()->create();
        $url = '/api/admin/users/'.$person->id.'/password';
        $this->actingAs($admin)->postJson($url, ['password' => 'short'])->assertUnprocessable();
        $password = bin2hex(random_bytes(18));
        $this->postJson($url, ['password' => $password])->assertOk()->assertJsonMissingPath('data.password');
        $person->refresh();
        $this->assertTrue(Hash::check($password, $person->password));
        $this->assertSame(1, (int) $person->session_version);
        $audit = DB::table('administrative_operations')->where('resource_id', $person->id)->sole();
        $this->assertSame('password_reset', $audit->operation);
        $this->assertSame([], json_decode($audit->changes, true));
        $this->actingAs($person)->get('/api/auth/me')->assertUnauthorized();
    }

    public function test_category_parent_validation_and_administrative_audit_rollback(): void
    {
        $admin = User::factory()->admin()->create();
        $root = Category::factory()->create();
        $foreign = Category::factory()->create();
        $this->actingAs($admin)->patchJson('/api/admin/categories/'.$root->id, ['parent_id' => $foreign->id])->assertUnprocessable();
        DB::beginTransaction();
        app(SaveCatalogEntry::class)->execute($admin, AdminCatalog::Categories, $root->id, ['name' => 'Temporary change']);
        $this->assertDatabaseHas('administrative_operations', ['actor_id' => $admin->id, 'resource_id' => $root->id]);
        DB::rollBack();
        $this->assertDatabaseMissing('administrative_operations', ['actor_id' => $admin->id]);
        $this->assertNotSame('Temporary change', $root->fresh()->name);
    }
}
