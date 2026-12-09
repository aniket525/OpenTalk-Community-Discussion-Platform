<?php

namespace App\Http\Requests;

use App\Enums\ProfileRoleKey;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('username')) {
            $this->merge([
                'username' => Str::lower(trim((string) $this->input('username'))),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var User $target */
        $target = $this->route('user');

        return [
            'name' => ['required', 'string', 'max:255'],
            'username' => [
                'required',
                'string',
                'min:3',
                'max:32',
                'alpha_dash:ascii',
                Rule::unique('users', 'username')->ignore($target->id),
            ],
            'bio' => ['nullable', 'string', 'max:500'],
            'location' => ['nullable', 'string', 'max:120'],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            'education' => ['nullable', 'string', 'max:180'],
            'profession' => ['nullable', 'string', 'max:180'],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'avatar' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'cover' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'remove_avatar' => ['nullable', 'boolean'],
            'remove_cover' => ['nullable', 'boolean'],
            'role_keys' => ['nullable', 'array', 'max:5'],
            'role_keys.*' => ['string', Rule::in(ProfileRoleKey::values())],
            'skills_text' => ['nullable', 'string', 'max:500'],
            'interests_text' => ['nullable', 'string', 'max:500'],
            'is_private' => ['nullable', 'boolean'],
            'require_follow_approval' => ['nullable', 'boolean'],
            'profile_visibility' => ['nullable', Rule::in(['public', 'followers', 'private'])],
            'activity_visibility' => ['nullable', Rule::in(['public', 'followers', 'private'])],
            'likes_visibility' => ['nullable', Rule::in(['public', 'followers', 'private'])],
            'message_permission' => ['nullable', Rule::in(['everyone', 'followers', 'nobody'])],
        ];
    }
}
