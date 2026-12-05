<?php

namespace App\Http\Controllers\Tickets;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Enums\TicketVisibility;
use App\Http\Requests\Tickets\DestinationCategoriesRequest;
use App\Http\Requests\Tickets\TicketPageRequest;
use App\Http\Requests\Tickets\TicketRequest;
use App\Http\Resources\CatalogItemResource;
use App\Http\Resources\CategoryOptionResource;
use App\Models\Category;
use App\Models\Department;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Authorization\TicketAccess;
use App\Services\Tickets\TicketListing;
use App\Services\Tickets\TicketPriorityResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

final class TicketOptionsController
{
    private const FILTER_MODELS = [
        'requester_department_id' => Department::class,
        'destination_department_id' => Department::class,
        'category_id' => Category::class,
        'requester_id' => User::class,
        'assigned_to_id' => User::class,
    ];

    public function filters(TicketRequest $request): array
    {
        return ['data' => [
            'statuses' => TicketStatus::cases(), 'priorities' => TicketPriority::cases(),
            'visibilities' => TicketVisibility::cases(), 'sort_fields' => TicketListing::SORT_FIELDS,
            'reference_filters' => array_keys(self::FILTER_MODELS),
        ]];
    }

    public function filterValues(TicketPageRequest $request, string $field, TicketAccess $access): AnonymousResourceCollection
    {
        $model = self::FILTER_MODELS[$field] ?? abort(404);
        $visibleIds = $access->visibleTickets($request->user())->select($field);
        $page = $model::query()->whereIn('id', $visibleIds)->orderBy('name')->orderBy('id')
            ->paginate($request->integer('per_page', 25), ['id', 'name'])->appends($request->validated());

        return CatalogItemResource::collection($page);
    }

    private function destinations(?Ticket $ticket): Builder
    {
        return Department::query()->where('is_active', true)->where('accepts_tickets', true)
            ->when($ticket, fn ($query) => $query->where('id', '<>', $ticket->destination_department_id));
    }

    public function departments(TicketRequest $request, ?Ticket $ticket = null): AnonymousResourceCollection
    {
        return CatalogItemResource::collection($this->destinations($ticket)->orderBy('name')->orderBy('id')->get(['id', 'name']));
    }

    public function destinationCategories(DestinationCategoriesRequest $request, TicketPriorityResolver $priorities, ?Ticket $ticket = null): AnonymousResourceCollection
    {
        $id = $request->integer('destination_department_id');
        abort_unless($this->destinations($ticket)->whereKey($id)->exists(), 404);

        return $this->categories($id, $ticket === null ? $priorities : null);
    }

    public function currentCategories(TicketRequest $request, Ticket $ticket): AnonymousResourceCollection
    {
        return $this->categories($ticket->destination_department_id);
    }

    private function categories(int $departmentId, ?TicketPriorityResolver $priorities = null): AnonymousResourceCollection
    {
        // Only roots and descendants reachable through valid parents can be selected.
        $rows = DB::select(<<<'SQL'
            WITH RECURSIVE eligible AS (
                SELECT id, name, parent_id, department_id, sort_order, default_priority FROM categories
                WHERE department_id = ? AND is_active AND parent_id IS NULL
                UNION ALL
                SELECT c.id, c.name, c.parent_id, c.department_id, c.sort_order, c.default_priority
                FROM categories c JOIN eligible p ON p.id = c.parent_id AND p.department_id = c.department_id
                WHERE c.is_active
            )
            SELECT id, name, parent_id, department_id, default_priority, true AS is_active
            FROM eligible ORDER BY sort_order, name, id
            SQL, [$departmentId]);

        if ($priorities === null) {
            return CategoryOptionResource::collection(collect($rows));
        }

        $categories = Category::hydrate(array_map(fn ($row) => (array) $row, $rows))->keyBy('id');
        foreach ($categories as $category) {
            $category->setRelation('parent', $category->parent_id === null ? null : $categories->get($category->parent_id));
        }
        foreach ($categories as $category) {
            $category->automatic_priority = $priorities->resolve($category)->value;
        }

        return CategoryOptionResource::collection($categories->values());
    }

    public function assignees(TicketRequest $request, Ticket $ticket): AnonymousResourceCollection
    {
        return CatalogItemResource::collection(User::eligibleForAssignment($ticket->destination_department_id)
            ->orderBy('name')->orderBy('id')->get(['id', 'name']));
    }
}
