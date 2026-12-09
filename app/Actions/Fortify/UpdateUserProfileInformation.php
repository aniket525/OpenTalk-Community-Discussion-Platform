<?php

namespace App\Actions\Fortify;

use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\UpdatesUserProfileInformation;

class UpdateUserProfileInformation implements UpdatesUserProfileInformation
{
    /**
     * Validate and update the given user's profile information.
     *
     * @param  array<string, string>  $input
     *
     * @throws ValidationException
     */
    public function update(User $user, array $input): void
    {
        $normalized = [
            ...$input,
            'username' => isset($input['username']) ? Str::lower(trim($input['username'])) : $user->username,
        ];

        Validator::make($normalized, [
            'name' => ['required', 'string', 'max:255'],
            'username' => [
                'required',
                'string',
                'min:3',
                'max:32',
                'alpha_dash:ascii',
                Rule::unique('users')->ignore($user->id),
            ],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users')->ignore($user->id),
            ],
            'bio' => ['nullable', 'string', 'max:500'],
        ])->validateWithBag('updateProfileInformation');

        $user->forceFill([
            'name' => $normalized['name'],
            'username' => $normalized['username'],
            'email' => $normalized['email'],
            'bio' => $normalized['bio'] ?? $user->bio,
        ])->save();
    }
}
