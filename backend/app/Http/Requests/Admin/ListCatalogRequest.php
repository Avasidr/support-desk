<?php

namespace App\Http\Requests\Admin;

use App\Enums\AdminCatalog;
use App\Enums\SupportRole;
use App\Enums\UserRole;
use App\Http\Requests\Tickets\TicketRequest;
use Illuminate\Validation\Rule;

final class ListCatalogRequest extends TicketRequest
{
    public function rules(): array
    {
        $catalog = AdminCatalog::from($this->route('catalog'));

        return [
            'page' => ['integer', 'min:1'],
            'per_page' => ['integer', 'between:1,100'],
            'is_active' => ['boolean'],
        ] + match ($catalog) {
            AdminCatalog::Users => [
                'q' => ['string', 'max:120'],
                'department_id' => ['integer', 'min:1'],
                'role' => [Rule::enum(UserRole::class)],
            ],
            AdminCatalog::Departments => ['q' => ['string', 'max:120'], 'accepts_tickets' => ['boolean']],
            AdminCatalog::Memberships => [
                'user_id' => ['integer', 'min:1'],
                'department_id' => ['integer', 'min:1'],
                'role' => [Rule::enum(SupportRole::class)],
            ],
            AdminCatalog::Categories => [
                'q' => ['string', 'max:120'],
                'department_id' => ['required', 'integer', 'min:1'],
                'parent_id' => ['nullable', 'integer', 'min:1'],
            ],
        };
    }
}
