<?php

namespace Database\Seeders;

use App\Enums\GroupVisibility;
use App\Enums\ProfileRoleKey;
use App\Models\Bookmark;
use App\Models\Community;
use App\Models\Group;
use App\Models\Post;
use App\Models\PostLike;
use App\Models\User;
use App\Services\GroupService;
use App\Services\SocialPostService;
use Illuminate\Database\Seeder;

class SocialDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (Post::query()->whereNull('thread_id')->exists()) {
            return;
        }

        $ananya = User::where('username', 'ananya')->first();
        $rohan = User::where('username', 'rohan')->first();
        $tara = User::where('username', 'tara')->first();

        if (! $ananya || ! $rohan || ! $tara) {
            return;
        }

        $ananya->profile()->updateOrCreate(['user_id' => $ananya->id], [
            'profession' => 'Backend Engineer',
            'location' => 'Bengaluru',
        ]);
        $ananya->profileRoles()->firstOrCreate(['role_key' => ProfileRoleKey::SoftwareEngineer]);
        $ananya->skills()->firstOrCreate(['name' => 'Laravel']);
        $ananya->skills()->firstOrCreate(['name' => 'MySQL']);
        $ananya->interests()->firstOrCreate(['name' => 'Distributed Systems']);

        $rohan->following()->syncWithoutDetaching([$ananya->id => ['status' => 'accepted', 'accepted_at' => now()]]);

        $socialPosts = app(SocialPostService::class);
        $engineering = Community::where('slug', 'engineering')->first();
        $design = Community::where('slug', 'design')->first();

        $p1 = $socialPosts->createPost($ananya, [
            'body' => 'Welcome to the refreshed OpenTalk feed! Explore #Laravel #Architecture and join structured #Communities.',
            'community_id' => $engineering?->id,
            'visibility' => 'public',
        ]);

        $socialPosts->createPost($tara, [
            'body' => 'Designing clean dark and light UI surfaces with accessible contrast. #Design #Accessibility',
            'community_id' => $design?->id,
            'quoted_post_id' => $p1->id,
            'visibility' => 'public',
        ]);

        PostLike::firstOrCreate([
            'post_id' => $p1->id,
            'user_id' => $rohan->id,
        ], ['created_at' => now()]);
        $p1->forceFill(['likes_count' => $p1->likes()->count()])->save();

        Bookmark::firstOrCreate([
            'post_id' => $p1->id,
            'user_id' => $rohan->id,
        ], ['created_at' => now()]);

        if (! Group::query()->exists()) {
            $group = app(GroupService::class)->createGroup($ananya, [
                'name' => 'OpenTalk Systems Builders',
                'slug' => 'adda-systems-builders',
                'description' => 'Peer code reviews, database indexing notes, and open-source sprints.',
                'community_id' => $engineering?->id,
                'visibility' => GroupVisibility::Public->value,
                'initial_rule' => 'Keep feedback constructive and back claims with benchmarks.',
            ]);

            $socialPosts->createPost($ananya, [
                'body' => 'Weekly systems showcase thread is open! #Backend #MySQL',
                'group_id' => $group->id,
            ]);
        }
    }
}
