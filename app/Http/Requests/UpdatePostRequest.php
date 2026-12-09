<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesMediaUploads;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePostRequest extends FormRequest
{
    use ValidatesMediaUploads;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge([
            'body' => ['required', 'string', 'min:2', 'max:20000'],
        ], $this->mediaUploadRules(allowRemoval: true));
    }
}
