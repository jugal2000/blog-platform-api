<?php

namespace App\Http\Requests\Comment;

use App\Services\HtmlSanitizer;
use Illuminate\Foundation\Http\FormRequest;

class StoreCommentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:5000'],
        ];
    }

    /** Section C1: strip ALL HTML from comment bodies before storing. */
    protected function prepareForValidation(): void
    {
        if ($this->has('body')) {
            $this->merge([
                'body' => app(HtmlSanitizer::class)->stripAll((string) $this->input('body')),
            ]);
        }
    }
}
