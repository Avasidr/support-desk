<?php

namespace App\Http\Requests\Admin;

use App\Enums\AdminCatalog;
use App\Enums\SupportRole;
use App\Enums\TicketPriority;
use App\Enums\UserRole;
use App\Http\Requests\Tickets\TicketRequest;
use Illuminate\Validation\Rule;

final class SaveCatalogRequest extends TicketRequest
{
    public function rules(): array
    {
        $create = $this->isMethod('POST');
        $required = $create ? 'required' : 'sometimes';
        $id = ['required', 'integer', 'min:1'];
        $password = ['bail', 'required', 'string', 'min:14', function ($field, $value, $fail) {
            if (strlen($value) > 72) {
                $fail('Passwords may contain up to 72 bytes.');
            }
        }];
        if ($this->routeIs('admin.password')) {
            return ['password' => $password];
        }

        $common = ['is_active' => ['boolean']];
        $catalog = ['name' => [$required, 'filled', 'string', 'max:120'], 'sort_order' => ['integer', 'between:0,32767']];

        return $common + match (AdminCatalog::from($this->route('catalog'))) {
            AdminCatalog::Users => [
                'name' => [$required, 'filled', 'string', 'max:120'],
                'email' => [$required, 'email', 'max:255'],
                'department_id' => ['nullable', 'integer', 'min:1'],
                'role' => [$required, Rule::enum(UserRole::class)],
            ] + ($create ? ['password' => $password] : []),
            AdminCatalog::Departments => $catalog + [
                'code' => [$required, 'filled', 'string', 'max:50'],
                'color' => ['nullable', 'regex:/^#[0-9a-f]{6}$/iD'],
                'accepts_tickets' => ['boolean'],
            ],
            AdminCatalog::Memberships => ['role' => [$required, Rule::enum(SupportRole::class)]]
                + ($create ? ['department_id' => $id, 'user_id' => $id] : []),
            AdminCatalog::Categories => $catalog + [
                'code' => [$required, 'filled', 'string', 'max:60'],
                'parent_id' => ['nullable', 'integer', 'min:1'],
                'default_priority' => ['nullable', Rule::enum(TicketPriority::class)],
            ] + ($create ? ['department_id' => $id] : []),
        };
    }
}
