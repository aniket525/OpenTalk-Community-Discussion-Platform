<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSocialPostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'min:1', 'max:500'],
            'community_id' => ['nullable', 'integer', 'exists:communities,id'],
            'group_id' => ['nullable', 'integer', 'exists:groups,id'],
            'quoted_post_id' => ['nullable', 'integer', 'exists:posts,id'],
            'visibility' => ['nullable', Rule::in(['public', 'followers', 'community', 'group'])],
            'images' => ['nullable', 'array', 'max:4'],
            'images.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ];
    }
}
