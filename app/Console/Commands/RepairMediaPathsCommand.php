<?php

namespace App\Console\Commands;

use App\Models\Group;
use App\Models\UserProfile;
use Illuminate\Console\Command;

class RepairMediaPathsCommand extends Command
{
    protected $signature = 'adda:repair-media-paths';

    protected $description = 'Safely normalize stored relative public storage paths on profiles and groups without deleting data';

    public function handle(): int
    {
        $repaired = 0;

        UserProfile::query()->chunkById(100, function ($profiles) use (&$repaired): void {
            foreach ($profiles as $profile) {
                $avatar = UserProfile::normalizePublicPath($profile->avatar_path);
                $cover = UserProfile::normalizePublicPath($profile->cover_path);

                if ($avatar !== $profile->avatar_path || $cover !== $profile->cover_path) {
                    $profile->forceFill([
                        'avatar_path' => $avatar,
                        'cover_path' => $cover,
                    ])->save();
                    $repaired++;
                }
            }
        });

        Group::query()->chunkById(100, function ($groups) use (&$repaired): void {
            foreach ($groups as $group) {
                $avatar = UserProfile::normalizePublicPath($group->avatar_path);
                $cover = UserProfile::normalizePublicPath($group->cover_path);

                if ($avatar !== $group->avatar_path || $cover !== $group->cover_path) {
                    $group->forceFill([
                        'avatar_path' => $avatar,
                        'cover_path' => $cover,
                    ])->save();
                    $repaired++;
                }
            }
        });

        $this->info("Normalized {$repaired} media path record(s).");

        return self::SUCCESS;
    }
}
