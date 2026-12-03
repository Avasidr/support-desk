<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class CategoryOptionResource extends CatalogItemResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + ['parent_id' => $this->parent_id];
    }
}
