<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Collaboration\Status;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListCollaborationsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            /** `now` (what is going on: the visit, content, what can still be rated), `requests`, `sent` (a brand's own invitations to creators), `upcoming`, `today` (confirmed for today), `delivery`, `past`, or omit for all. */
            'scope' => ['nullable', 'in:now,requests,sent,upcoming,delivery,past,today'],
            /** Only those that stand like this: `delivered`, `completed`, `cancelled`… */
            'status' => ['nullable', Rule::enum(Status::class)],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ];
    }
}
