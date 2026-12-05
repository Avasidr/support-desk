<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class CategoryOptionResource extends CatalogItemResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'parent_id' => $this->parent_id,
            'automatic_priority' => $this->when(isset($this->automatic_priority), fn () => $this->automatic_priority),
        ];
    }
}
