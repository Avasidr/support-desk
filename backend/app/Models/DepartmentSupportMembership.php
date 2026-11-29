<?php

namespace App\Models;

use App\Enums\SupportRole;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DepartmentSupportMembership extends Model
{
    use HasFactory;

    protected $attributes = ['is_active' => true];

    #[Scope]
    protected function activeInActiveDepartment(Builder $query): void
    {
        $query->where('is_active', true)
            ->whereHas('department', fn (Builder $department) => $department->where('is_active', true));
    }

    protected function casts(): array
    {
        return ['role' => SupportRole::class, 'is_active' => 'boolean'];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
