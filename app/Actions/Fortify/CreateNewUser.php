<?php

namespace App\Actions\Fortify;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\SettingService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     *
     * @throws ValidationException
     */
    public function create(array $input): User
    {
        if (! app(SettingService::class)->registrationEnabled()) {
            abort(403, 'New registrations are currently closed.');
        }

        $normalized = [
            ...$input,
            'username' => isset($input['username']) ? Str::lower(trim($input['username'])) : '',
        ];

        Validator::make($normalized, [
            'name' => ['required', 'string', 'max:255'],
            'username' => [
                'required',
                'string',
                'min:3',
                'max:32',
                'alpha_dash:ascii',
                Rule::unique(User::class),
            ],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique(User::class),
            ],
            'password' => $this->passwordRules(),
        ])->validate();

        $user = new User([
            'name' => $normalized['name'],
            'username' => $normalized['username'],
            'email' => $normalized['email'],
            'password' => Hash::make($normalized['password']),
        ]);
        $user->role = UserRole::Member;
        $user->save();

        return $user;
    }
}
