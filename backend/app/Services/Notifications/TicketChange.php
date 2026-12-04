<?php

namespace App\Services\Notifications;

use App\Enums\TicketMessageType;
use App\Models\TicketActivity;
use App\Models\TicketMessage;

/** References to committed-domain content. Bodies and history metadata never enter a job. */
final readonly class TicketChange
{
    public function __construct(
        public string $kind,
        public string $source,
        public int $id,
        public ?int $previous = null,
        public ?int $attachmentActivity = null,
    ) {}

    public static function activity(TicketActivity $activity): self
    {
        return new self($activity->type->value, 'activity', $activity->id,
            $activity->type->value === 'UNASSIGNED' ? $activity->metadata['from'] : null);
    }

    public static function message(TicketMessage $message): self
    {
        return new self($message->type === TicketMessageType::INTERNAL ? 'INTERNAL_NOTE' : 'PUBLIC_REPLY', 'message', $message->id);
    }

    public function sendsMail(): bool
    {
        return in_array($this->kind, ['CREATED', 'ASSIGNED', 'PUBLIC_REPLY', 'DEPARTMENT_CHANGED', 'CLOSED', 'REOPENED'], true);
    }

    public function precedence(): int
    {
        return match ($this->kind) {
            'DEPARTMENT_CHANGED', 'CLOSED', 'REOPENED' => 3,
            'PUBLIC_REPLY', 'INTERNAL_NOTE' => 2,
            'ASSIGNED', 'UNASSIGNED' => 1,
            default => 0,
        };
    }
}
