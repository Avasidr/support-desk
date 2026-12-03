<?php

namespace App\Http\Requests\Tickets;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class TicketRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $body = $this->getContent();
        if ($body === '' && ! $this->request->count() && ! $this->files->count()) {
            return;
        }
        abort_if($this->isMethod('GET') || $this->isMethod('HEAD'), 400);
        abort_unless($this->isJson(), 415);
        abort_unless(json_validate($body) && str_starts_with(ltrim($body), '{'), 400);
    }

    public function rules(): array
    {
        return [];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $allowed = array_keys($this->rules());
            $unexpected = array_diff(array_keys($this->all()), $allowed);
            if ($unexpected || (! in_array($this->method(), ['GET', 'HEAD'], true) && $this->query->count() > 0)) {
                $validator->errors()->add('parameters', 'Unexpected request parameters.');
            }
            foreach ($this->all() as $key => $value) {
                if (is_string($value) && str_contains($value, "\0")) {
                    $validator->errors()->add($key, 'Null characters are not allowed.');
                }
            }
        }];
    }
}
