<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Department extends Model
{
    use HasFactory;

    protected $fillable = ['code', 'name', 'color', 'accepts_tickets', 'is_active', 'sort_order'];

    protected $attributes = ['accepts_tickets' => true, 'is_active' => true, 'sort_order' => 0];

    protected function casts(): array
    {
        return [
            'accepts_tickets' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function supportMemberships(): HasMany
    {
        return $this->hasMany(DepartmentSupportMembership::class);
    }

    public function categories(): HasMany
    {
        return $this->hasMany(Category::class);
    }

    public function incomingTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'destination_department_id');
    }

    public function originatingTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'requester_department_id');
    }
}
