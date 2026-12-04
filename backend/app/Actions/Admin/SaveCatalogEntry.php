<?php

namespace App\Actions\Admin;

use App\Enums\AdminCatalog;
use App\Enums\UserRole;
use App\Jobs\RefreshTicketWorkspace;
use App\Models\Category;
use App\Models\Department;
use App\Models\DepartmentSupportMembership;
use App\Models\User;
use App\Services\Authorization\DomainLocks;
use App\Services\Notifications\PersonalChannel;
use App\Services\Notifications\TicketDelivery;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class SaveCatalogEntry
{
    public function execute(User $actor, AdminCatalog $type, ?int $id, array $data): Model
    {
        if (isset($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        }
        try {
            return DB::transaction(function () use ($actor, $type, $id, $data) {
                $model = $type->model();
                // Membership endpoints cannot move a membership. Category departments are immutable.
                $entry = $id === null ? new $model : $model::findOrFail($id);
                $userId = match ($type) {
                    AdminCatalog::Users => $id,
                    AdminCatalog::Memberships => $entry->user_id ?? $data['user_id'],
                    default => null,
                };
                $departmentId = match ($type) {
                    AdminCatalog::Departments => $id,
                    AdminCatalog::Categories, AdminCatalog::Memberships => $entry->department_id ?? $data['department_id'],
                    default => null,
                };

                if ($type === AdminCatalog::Users && (isset($data['role']) || array_key_exists('is_active', $data))) {
                    DB::selectOne("SELECT pg_advisory_xact_lock(hashtextextended('desk:active-admins', 0))", [], false);
                }
                DomainLocks::users([$actor->id], [$userId]);
                DomainLocks::departments([$data['department_id'] ?? null], [$departmentId]);
                $currentActor = User::findOrFail($actor->id);
                abort_unless((int) $actor->session_version === (int) $currentActor->session_version, 401);
                Gate::forUser($currentActor)->authorize('administer');
                if ($id !== null) {
                    $entry->refresh();
                }
                if (isset($data['department_id']) && ! Department::whereKey($data['department_id'])->exists()) {
                    throw ValidationException::withMessages(['department_id' => 'Unknown department.']);
                }
                if (isset($data['user_id']) && ! User::whereKey($data['user_id'])->exists()) {
                    throw ValidationException::withMessages(['user_id' => 'Unknown user.']);
                }
                if ($type === AdminCatalog::Categories && isset($data['parent_id'])) {
                    $this->checkParent($departmentId, $id, $data['parent_id']);
                }
                $before = $entry->only($type->fields());
                $wasAdmin = $entry instanceof User && $entry->exists && $entry->is_active && $entry->role === UserRole::ADMIN;
                $entry->forceFill($data);
                if ($wasAdmin && (! $entry->is_active || $entry->role !== UserRole::ADMIN)
                    && ! User::whereKeyNot($id)->where('role', UserRole::ADMIN)->where('is_active', true)->exists()) {
                    abort(409, 'An active administrator is required.');
                }
                $revoke = $entry instanceof User && $entry->exists &&
                    ($entry->isDirty('password') || ($entry->isDirty('is_active') && ! $entry->is_active));
                if ($revoke) {
                    $entry->session_version++;
                    $entry->remember_token = null;
                }
                if ($entry instanceof User && $entry->exists && $entry->isDirty('email')) {
                    $entry->email_verified_at = null;
                }
                $changes = [];
                foreach ($entry->only($type->fields()) as $key => $value) {
                    if ($key !== 'id' && ($id === null || $value !== $before[$key])) {
                        $changes[$key] = ['from' => $before[$key], 'to' => $value];
                    }
                }
                if (! $entry->save()) {
                    throw new \RuntimeException('Administrative write was cancelled.');
                }
                if ($revoke) {
                    DB::table('sessions')->where('user_id', $entry->id)->delete();
                }
                if ($changes || $revoke || $id === null) {
                    DB::table('administrative_operations')->insert([
                        'actor_id' => $actor->id, 'resource' => $type->value, 'resource_id' => $entry->id,
                        'operation' => $id === null ? 'created' : (isset($data['password']) ? 'password_reset' : 'updated'),
                        'changes' => json_encode($changes, JSON_THROW_ON_ERROR),
                    ]);
                    $this->invalidate($type, $entry, $changes);
                }

                return $entry->refresh();
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['resource' => 'This entry already exists.']);
        }
    }

    private function checkParent(int $departmentId, ?int $id, int $parent): void
    {
        $visited = $id === null ? [] : [$id => true];
        while ($parent !== null) {
            $node = Category::where('department_id', $departmentId)->find($parent);
            if (! $node || isset($visited[$parent])) {
                throw ValidationException::withMessages(['parent_id' => 'Invalid category hierarchy.']);
            }
            $visited[$parent] = true;
            $parent = $node->parent_id;
        }
    }

    private function invalidate(AdminCatalog $type, Model $entry, array $changes): void
    {
        if (! config('ticket_delivery.realtime')) {
            return;
        }
        $online = PersonalChannel::sessions()->select('user_id');
        $admins = User::where('is_active', true)->where('role', UserRole::ADMIN)->whereIn('id', $online)->pluck('id');
        foreach ($admins as $id) {
            $job = new RefreshTicketWorkspace($id);
            $job->accessChanged = true;
            $job->adminsOnly = true;
            TicketDelivery::enqueue($job);
        }
        $department = null;
        $users = PersonalChannel::sessions()->distinct()->whereNotIn('user_id', $admins);
        if ($type === AdminCatalog::Users || $type === AdminCatalog::Memberships) {
            $users->where('user_id', $type === AdminCatalog::Users ? $entry->id : $entry->user_id);
        } elseif ($type === AdminCatalog::Departments && isset($changes['is_active'])) {
            $department = $entry->id;
            $users->whereIn('user_id', DepartmentSupportMembership::where('department_id', $department)
                ->where('is_active', true)->select('user_id'));
        } else {
            return;
        }
        foreach ($users->pluck('user_id') as $userId) {
            $job = new RefreshTicketWorkspace($userId);
            $job->accessChanged = true;
            $job->membershipDepartment = $department;
            TicketDelivery::enqueue($job);
        }
    }
}
