<?php

namespace App\Http\Controllers\Notifications;

use App\Http\Controllers\Controller;
use App\Http\Requests\Notifications\ListNotificationsRequest;
use App\Http\Requests\Tickets\TicketRequest;
use App\Http\Resources\TicketNotificationResource;
use App\Jobs\RefreshTicketWorkspace;
use App\Services\Authorization\DomainLocks;
use App\Services\Notifications\TicketDelivery;
use App\Services\Notifications\TicketInbox;
use Illuminate\Support\Facades\DB;

final class NotificationController extends Controller
{
    public function __construct(private TicketInbox $inbox) {}

    public function index(ListNotificationsRequest $request)
    {
        $query = $this->inbox->visible($request->user());
        match ($request->validated('status')) {
            'read' => $query->whereNotNull('read_at'),
            'unread' => $query->whereNull('read_at'),
            default => null,
        };

        return TicketNotificationResource::collection($query->orderByDesc('created_at')->orderByDesc('id')
            ->paginate($request->integer('per_page', 25))->withQueryString());
    }

    public function unreadCount(TicketRequest $request)
    {
        return response()->json(['data' => ['unread_count' => $this->inbox->visible($request->user())->whereNull('read_at')->count()]]);
    }

    public function read(TicketRequest $request, ?string $notification = null)
    {
        DB::transaction(function () use ($request, $notification) {
            $actor = $request->user();
            DomainLocks::users([$actor->id]);
            $current = $actor->fresh();
            abort_unless($current->is_active && (int) $current->session_version === (int) $actor->session_version, 401);
            DomainLocks::departments($current->supportMemberships()->where('is_active', true)->pluck('department_id')->all());
            $query = $this->inbox->visible($current);
            if ($notification !== null) {
                $query->whereKey($notification);
            }
            $changed = (clone $query)->whereNull('read_at')->update(['read_at' => now()]);
            if ($notification !== null && ! $changed) {
                abort_unless($query->exists(), 404);
            }
            if ($changed && config('ticket_delivery.realtime')) {
                TicketDelivery::enqueue(new RefreshTicketWorkspace($request->user()->id));
            }
        });

        return response()->noContent();
    }
}
