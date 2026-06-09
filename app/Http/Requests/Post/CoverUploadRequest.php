<?php

namespace App\Http\Requests\Post;

use Illuminate\Foundation\Http\FormRequest;

class CoverUploadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            // Section B5: jpeg/png only, max 2 MB.
            'cover' => ['required', 'file', 'mimes:jpeg,png', 'max:2048'],
        ];
    }
}
