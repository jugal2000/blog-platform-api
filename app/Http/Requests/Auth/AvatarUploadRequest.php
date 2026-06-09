<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class AvatarUploadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            // Section B5: jpeg/png only, max 2 MB (2048 KB).
            'avatar' => ['required', 'file', 'mimes:jpeg,png', 'max:2048'],
        ];
    }
}
