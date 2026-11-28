<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AuthenticatedUserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $department = $this->department;
        $memberships = $this->supportMemberships()
            ->where('is_active', true)
            ->whereHas('department', fn ($query) => $query->where('is_active', true))
            ->with('department')
            ->orderBy('department_id')
            ->get();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role->value,
            'department' => $department ? [
                'id' => $department->id,
                'name' => $department->name,
                'code' => $department->code,
            ] : null,
            'support_memberships' => $memberships->map(fn ($membership) => [
                'department_id' => $membership->department_id,
                'department_name' => $membership->department->name,
                'role' => $membership->role->value,
            ])->values()->all(),
            'last_login_at' => $this->last_login_at?->toISOString(),
        ];
    }
}
