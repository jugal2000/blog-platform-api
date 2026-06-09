<?php

namespace App\Http\Requests\Post;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePostStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        // Target status; the allowed-transition logic lives in the controller/service
        // (draft -> published, published -> archived).
        return [
            'status' => ['required', 'in:draft,published,archived'],
        ];
    }
}
