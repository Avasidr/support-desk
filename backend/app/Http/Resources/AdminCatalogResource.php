<?php

namespace App\Http\Resources;

use App\Enums\AdminCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class AdminCatalogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->resource->only(AdminCatalog::from($request->route('catalog'))->fields());
    }
}
