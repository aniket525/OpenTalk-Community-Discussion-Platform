<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class CreateAdminCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'adda:create-admin
                            {--name= : Administrator display name}
                            {--username= : Administrator username}
                            {--email= : Administrator email address}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Safely create the first administrator account for OpenTalk';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (User::query()->where('role', UserRole::Admin->value)->exists()) {
            $this->error('An administrator account already exists. Manage roles from the Admin panel.');

            return self::FAILURE;
        }

        $name = trim((string) ($this->option('name') ?: $this->ask('Display name')));
        $username = Str::lower(trim((string) ($this->option('username') ?: $this->ask('Username'))));
        $email = trim((string) ($this->option('email') ?: $this->ask('Email address')));
        $password = (string) $this->secret('Password (minimum 8 characters)');
        $passwordConfirmation = (string) $this->secret('Confirm password');

        $validator = Validator::make([
            'name' => $name,
            'username' => $username,
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $passwordConfirmation,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'min:3', 'max:32', 'alpha_dash:ascii', Rule::unique('users', 'username')],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $user = new User([
            'name' => $name,
            'username' => $username,
            'email' => $email,
            'password' => Hash::make($password),
        ]);
        $user->role = UserRole::Admin;
        $user->email_verified_at = now();
        $user->save();

        $this->info("Administrator account @{$user->username} ({$user->email}) created.");

        return self::SUCCESS;
    }
}
