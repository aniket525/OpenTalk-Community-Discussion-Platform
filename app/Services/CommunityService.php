<?php

namespace App\Services;

use App\Models\Community;
use App\Models\CommunityMember;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CommunityService
{
    public function toggleMembership(User $user, Community $community): bool
    {
        if (! $community->is_active) {
            throw ValidationException::withMessages([
                'community' => 'This community is currently inactive.',
            ]);
        }

        return DB::transaction(function () use ($user, $community): bool {
            $existing = CommunityMember::query()
                ->where('community_id', $community->id)
                ->where('user_id', $user->id)
                ->first();

            if ($existing) {
                $existing->delete();
                $joined = false;
            } else {
                CommunityMember::create([
                    'community_id' => $community->id,
                    'user_id' => $user->id,
                    'role' => 'member',
                    'joined_at' => now(),
                ]);
                $joined = true;
            }

            $community->forceFill([
                'members_count' => $community->members()->count(),
            ])->save();

            return $joined;
        });
    }
}
