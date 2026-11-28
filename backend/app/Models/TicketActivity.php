<?php

namespace App\Models;

use App\Enums\TicketActivityType;
use App\Enums\TicketContentVisibility;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TicketActivity extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    protected $attributes = ['metadata' => '{}'];

    protected function casts(): array
    {
        return [
            'type' => TicketActivityType::class,
            'visibility' => TicketContentVisibility::class,
            'metadata' => 'array',
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
