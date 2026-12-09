<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSettingsRequest extends FormRequest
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
            'site_name' => ['required', 'string', 'min:2', 'max:60'],
            'site_tagline' => ['required', 'string', 'min:2', 'max:160'],
            'registration_enabled' => ['required', 'string', Rule::in(['0', '1'])],
            'threads_per_page' => ['required', 'integer', 'min:5', 'max:50'],
            'posting_guidelines' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
