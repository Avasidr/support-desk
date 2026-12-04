<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\SaveCatalogEntry;
use App\Enums\AdminCatalog;
use App\Http\Requests\Admin\ListCatalogRequest;
use App\Http\Requests\Admin\SaveCatalogRequest;
use App\Http\Resources\AdminCatalogResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class CatalogController
{
    public function index(ListCatalogRequest $request, string $catalog): AnonymousResourceCollection
    {
        $type = AdminCatalog::from($catalog);
        $query = $type->model()::query()->select($type->fields());
        $filters = $request->validated();
        if (isset($filters['q'])) {
            $pattern = '%'.addcslashes($filters['q'], '\\%_').'%';
            $query->where(fn ($search) => $search->whereLike('name', $pattern)
                ->orWhereLike($type === AdminCatalog::Users ? 'email' : 'code', $pattern));
        }
        foreach (['department_id', 'user_id', 'is_active', 'role', 'accepts_tickets', 'parent_id'] as $field) {
            if (array_key_exists($field, $filters)) {
                $query->where($field, $filters[$field]);
            }
        }
        if (in_array($type, [AdminCatalog::Categories, AdminCatalog::Departments], true)) {
            $query->orderBy('sort_order');
        }

        return AdminCatalogResource::collection($query->orderBy('id')->paginate($filters['per_page'] ?? 25)->withQueryString());
    }

    public function show(string $catalog, string $id): AdminCatalogResource
    {
        $type = AdminCatalog::from($catalog);

        return new AdminCatalogResource($type->model()::query()->select($type->fields())->findOrFail($this->id($id)));
    }

    public function save(SaveCatalogRequest $request, SaveCatalogEntry $action, string $catalog, ?string $id = null)
    {
        $entry = $action->execute($request->user(), AdminCatalog::from($catalog), $id === null ? null : $this->id($id), $request->validated());

        return (new AdminCatalogResource($entry))->response()->setStatusCode($id === null ? 201 : 200);
    }

    private function id(string $value): int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404);

        return $id;
    }
}
