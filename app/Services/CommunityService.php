<?php

namespace App\Services;

use App\Models\Community;
use App\Models\CommunityMember;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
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
            $lockedCommunity = Community::query()
                ->whereKey($community->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedCommunity->is_active) {
                throw ValidationException::withMessages([
                    'community' => 'This community is currently inactive.',
                ]);
            }

            $existing = CommunityMember::query()
                ->where('community_id', $lockedCommunity->id)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                $existing->delete();
                $joined = false;
            } else {
                try {
                    CommunityMember::create([
                        'community_id' => $lockedCommunity->id,
                        'user_id' => $user->id,
                        'role' => 'member',
                        'joined_at' => now(),
                    ]);
                } catch (UniqueConstraintViolationException) {
                    // Concurrent join request already inserted the membership row.
                }
                $joined = true;
            }

            $count = $lockedCommunity->members()->count();
            $lockedCommunity->forceFill([
                'members_count' => $count,
            ])->save();
            $community->members_count = $count;

            return $joined;
        });
    }
}
