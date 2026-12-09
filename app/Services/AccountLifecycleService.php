<?php

namespace App\Services;

use App\Enums\ProfileRoleKey;
use App\Models\User;
use App\Models\UserSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class AccountLifecycleService
{
    public function trackSession(User $user, Request $request): ?UserSession
    {
        if (! $request->hasSession()) {
            return null;
        }

        $sessionId = $request->session()->getId();
        if ($sessionId === '') {
            return null;
        }

        $existing = UserSession::query()->where('session_id', $sessionId)->first();
        if ($existing && $existing->revoked_at !== null) {
            return $existing;
        }

        if ($existing && $existing->last_active_at && $existing->last_active_at->gt(now()->subMinute())) {
            return $existing;
        }

        return UserSession::query()->updateOrCreate(
            ['session_id' => $sessionId],
            [
                'user_id' => $user->id,
                'ip_address' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 500, ''),
                'last_active_at' => now(),
                'revoked_at' => null,
            ]
        );
    }

    public function revokeSession(User $user, string $sessionId): void
    {
        DB::transaction(function () use ($user, $sessionId): void {
            UserSession::query()
                ->where('user_id', $user->id)
                ->where('session_id', $sessionId)
                ->update(['revoked_at' => now()]);

            if (Schema::hasTable('sessions')) {
                DB::table('sessions')
                    ->where('user_id', $user->id)
                    ->where('id', $sessionId)
                    ->delete();
            }
        });
    }

    public function logoutOtherDevices(User $user, string $currentPassword, string $currentSessionId): void
    {
        Auth::logoutOtherDevices($currentPassword);

        DB::transaction(function () use ($user, $currentSessionId): void {
            UserSession::query()
                ->where('user_id', $user->id)
                ->where('session_id', '!=', $currentSessionId)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            if (Schema::hasTable('sessions')) {
                DB::table('sessions')
                    ->where('user_id', $user->id)
                    ->where('id', '!=', $currentSessionId)
                    ->delete();
            }
        });
    }

    public function deactivateAccount(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $user->forceFill([
                'is_active' => false,
                'deactivated_at' => now(),
            ])->save();

            $this->revokeAllSessions($user);
        });
    }

    public function requestDeletion(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $user->forceFill([
                'is_active' => false,
                'deactivated_at' => $user->deactivated_at ?? now(),
                'deletion_requested_at' => now(),
            ])->save();

            $this->revokeAllSessions($user);
        });
    }

    /**
     * @param  array{bio?: string|null, location?: string|null, profession?: string|null, role_keys?: list<string>, interests?: list<string>, theme?: string|null}  $data
     */
    public function completeOnboarding(User $user, array $data): User
    {
        return DB::transaction(function () use ($user, $data): User {
            $user->forceFill([
                'bio' => isset($data['bio']) ? trim((string) $data['bio']) : $user->bio,
                'onboarding_completed_at' => now(),
            ])->save();

            $user->profile()->updateOrCreate(
                ['user_id' => $user->id],
                [
                    'location' => isset($data['location']) ? trim((string) $data['location']) ?: null : null,
                    'profession' => isset($data['profession']) ? trim((string) $data['profession']) ?: null : null,
                ]
            );

            $roleKeys = collect($data['role_keys'] ?? [])
                ->filter(fn ($key) => in_array($key, ProfileRoleKey::values(), true))
                ->unique()
                ->values();

            $user->profileRoles()->delete();
            foreach ($roleKeys as $roleKey) {
                $user->profileRoles()->create(['role_key' => $roleKey]);
            }

            $interests = collect($data['interests'] ?? [])
                ->map(fn ($item) => Str::limit(trim((string) $item), 64, ''))
                ->filter()
                ->unique()
                ->take(10)
                ->values();

            $user->interests()->delete();
            foreach ($interests as $interest) {
                $user->interests()->create(['name' => $interest]);
            }

            $theme = in_array($data['theme'] ?? 'dark', ['light', 'dark', 'system'], true)
                ? $data['theme']
                : 'dark';

            $user->preferences()->updateOrCreate(
                ['user_id' => $user->id],
                ['theme' => $theme]
            );

            $user->privacySettings()->firstOrCreate(['user_id' => $user->id]);
            $user->notificationPreferences()->firstOrCreate(['user_id' => $user->id]);

            return $user;
        });
    }

    private function revokeAllSessions(User $user): void
    {
        UserSession::query()
            ->where('user_id', $user->id)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);

        if (Schema::hasTable('sessions')) {
            DB::table('sessions')
                ->where('user_id', $user->id)
                ->delete();
        }
    }
}
