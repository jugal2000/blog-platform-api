<?php

namespace App\Http\Requests\Post;

use App\Services\HtmlSanitizer;
use Illuminate\Foundation\Http\FormRequest;

class StorePostRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Verified-email + role checks are enforced by middleware and the PostPolicy.
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string'],
            'status' => ['sometimes', 'in:draft,published'],
            'category_ids' => ['sometimes', 'array'],
            'category_ids.*' => ['integer', 'exists:categories,id'],
            'tags' => ['sometimes', 'array'],
            'tags.*' => ['string', 'max:50'],
        ];
    }

    /**
     * Sanitise the post body BEFORE validation so only whitelisted HTML is stored
     * (Section C1 — implemented via the HtmlSanitizer service).
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('body')) {
            $this->merge([
                'body' => app(HtmlSanitizer::class)->allowBasic((string) $this->input('body')),
            ]);
        }
    }
}
