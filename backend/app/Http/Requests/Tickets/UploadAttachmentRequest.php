<?php

namespace App\Http\Requests\Tickets;

use App\Enums\TicketContentVisibility;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class UploadAttachmentRequest extends TicketRequest
{
    protected function prepareForValidation(): void
    {
        abort_unless(strtolower(trim(explode(';', $this->header('Content-Type', ''))[0])) === 'multipart/form-data', 415);
        abort_if((int) $this->server('CONTENT_LENGTH') > 11 * 1024 * 1024, 413);
        abort_if($this->attributes->get('single_upload_configured') === false, 503);
        if ($this->attributes->get('multipart_rejected')) {
            throw ValidationException::withMessages(['file' => 'Send one file per request.']);
        }
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file'],
            'visibility' => ['sometimes', Rule::enum(TicketContentVisibility::class)],
            'message_id' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
