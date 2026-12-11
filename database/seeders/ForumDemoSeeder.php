<?php

namespace Database\Seeders;

use App\Enums\ModerationAction;
use App\Enums\ReportStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Comment;
use App\Models\ModerationLog;
use App\Models\Post;
use App\Models\Report;
use App\Models\Thread;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class ForumDemoSeeder extends Seeder
{
    /**
     * Seed realistic users, moderators, threads, posts, comments, votes, reports, and logs.
     */
    public function run(): void
    {
        if (Thread::query()->exists()) {
            return;
        }

        DB::transaction(function (): void {
            $demoPassword = Hash::make(
                app()->isProduction()
                    ? Str::random(32)
                    : (string) config('app.seed_demo_password', env('ADDA_SEED_PASSWORD', 'password'))
            );

            $admin = $this->upsertUser(
                email: 'admin@adda.local',
                name: 'OpenTalk Admin',
                username: 'adda_admin',
                role: UserRole::Admin,
                bio: 'Platform administrator for OpenTalk.',
                hashedPassword: $demoPassword
            );

            $modGeneral = $this->upsertUser(
                email: 'maya@adda.local',
                name: 'Maya Lin',
                username: 'maya_mod',
                role: UserRole::Moderator,
                bio: 'Moderating General and Engineering.',
                hashedPassword: $demoPassword
            );

            $modDesign = $this->upsertUser(
                email: 'kabir@adda.local',
                name: 'Kabir Mehta',
                username: 'kabir_mod',
                role: UserRole::Moderator,
                bio: 'Moderating Design and Feedback.',
                hashedPassword: $demoPassword
            );

            $members = collect([
                ['email' => 'ananya@adda.local', 'name' => 'Ananya Rao', 'username' => 'ananya', 'bio' => 'Backend engineer and systems writer.'],
                ['email' => 'rohan@adda.local', 'name' => 'Rohan Das', 'username' => 'rohan', 'bio' => 'Building clean developer interfaces.'],
                ['email' => 'tara@adda.local', 'name' => 'Tara Kapoor', 'username' => 'tara', 'bio' => 'Product designer focused on accessibility.'],
                ['email' => 'arjun@adda.local', 'name' => 'Arjun Verma', 'username' => 'arjun_v', 'bio' => 'Database indexing nerd.'],
                ['email' => 'nadia@adda.local', 'name' => 'Nadia Karim', 'username' => 'nadia_k', 'bio' => 'Community organizer.'],
            ])->map(fn (array $data) => $this->upsertUser(
                email: $data['email'],
                name: $data['name'],
                username: $data['username'],
                role: UserRole::Member,
                bio: $data['bio'],
                hashedPassword: $demoPassword
            ));

            $categories = Category::query()->get()->keyBy('slug');

            $categories['general']->moderators()->syncWithoutDetaching([
                $modGeneral->id => ['assigned_by' => $admin->id],
            ]);
            $categories['engineering']->moderators()->syncWithoutDetaching([
                $modGeneral->id => ['assigned_by' => $admin->id],
            ]);
            $categories['design']->moderators()->syncWithoutDetaching([
                $modDesign->id => ['assigned_by' => $admin->id],
            ]);
            $categories['feedback']->moderators()->syncWithoutDetaching([
                $modDesign->id => ['assigned_by' => $admin->id],
            ]);

            $threadSpecs = [
                [
                    'category' => 'general',
                    'author' => $admin,
                    'title' => 'Welcome to OpenTalk: Community Guidelines and Posting Norms',
                    'slug' => 'welcome-to-adda-community-guidelines',
                    'pinned' => true,
                    'locked' => false,
                    'opening' => 'Welcome to **OpenTalk**. Keep discussions constructive, cite sources when making technical claims, and use the report button when something needs moderator attention.',
                    'replies' => [
                        ['user' => $members[0], 'body' => 'Glad to be here. Looking forward to deeper technical threads without algorithmic noise.'],
                        ['user' => $members[2], 'body' => 'The high-contrast layout makes long threads very easy to read.'],
                    ],
                ],
                [
                    'category' => 'general',
                    'author' => $members[4],
                    'title' => 'Introduce yourself and what you are building this month',
                    'slug' => 'introduce-yourself-this-month',
                    'pinned' => false,
                    'locked' => false,
                    'opening' => 'Share a quick note about your work, side projects, or topics you want to learn more about in the community.',
                    'replies' => [
                        ['user' => $members[1], 'body' => 'Working on a search indexer in PHP and benchmarking SQLite FTS5 against MySQL full-text indexes.'],
                    ],
                ],
                [
                    'category' => 'engineering',
                    'author' => $members[0],
                    'title' => 'Preventing N+1 queries in nested forum threads',
                    'slug' => 'preventing-n-plus-1-queries-in-nested-threads',
                    'pinned' => true,
                    'locked' => false,
                    'opening' => 'When loading a thread with paginated posts, post authors, comments, and current-user votes, eager loading `posts.author`, `posts.comments.author`, and filtered `votes` keeps query counts flat regardless of reply count.',
                    'replies' => [
                        ['user' => $members[3], 'body' => 'Adding a composite index on `(thread_id, is_hidden, created_at)` also avoids filesorts when paginating large threads.'],
                        ['user' => $modGeneral, 'body' => 'Agreed — caching `posts_count` on `threads` and `score` on `posts` helps category views stay fast too.'],
                    ],
                ],
                [
                    'category' => 'engineering',
                    'author' => $members[3],
                    'title' => 'Database-level uniqueness vs application checks for voting',
                    'slug' => 'database-uniqueness-vs-application-checks-for-voting',
                    'pinned' => false,
                    'locked' => false,
                    'opening' => 'Even with rate limits and validation, concurrent requests can pass `exists()` checks. A composite `UNIQUE(post_id, user_id)` constraint makes duplicate votes impossible.',
                    'replies' => [
                        ['user' => $members[0], 'body' => 'Wrap the vote toggle and `posts.score` recalculation inside `DB::transaction()` so the cached score never drifts.'],
                    ],
                ],
                [
                    'category' => 'design',
                    'author' => $members[2],
                    'title' => 'Why row-based thread lists outperform multi-column cards for scanning',
                    'slug' => 'row-based-thread-lists-vs-cards',
                    'pinned' => false,
                    'locked' => false,
                    'opening' => 'Single-column rows separated by hairline dividers let the eye scan titles, reply counts, and timestamps vertically at consistent anchors.',
                    'replies' => [
                        ['user' => $modDesign, 'body' => 'Especially on `#000000` backgrounds where `#242424` rules provide structure without heavy box shadows.'],
                    ],
                ],
                [
                    'category' => 'community',
                    'author' => $members[4],
                    'title' => 'Monthly community roundup: November highlights',
                    'slug' => 'monthly-community-roundup-november',
                    'pinned' => false,
                    'locked' => true,
                    'opening' => 'Archive of last month’s most active discussions and open-source releases shared by OpenTalk members.',
                    'replies' => [
                        ['user' => $members[1], 'body' => 'Thanks for putting these summaries together!'],
                    ],
                ],
                [
                    'category' => 'feedback',
                    'author' => $members[1],
                    'title' => 'Keyboard shortcut suggestions for thread navigation',
                    'slug' => 'keyboard-shortcut-suggestions-for-navigation',
                    'pinned' => false,
                    'locked' => false,
                    'opening' => 'Would love `j`/`k` navigation across thread rows and `/` to focus search when not typing in an input.',
                    'replies' => [
                        ['user' => $modDesign, 'body' => 'Logged for the polish phase — we will ensure any shortcuts respect active inputs and focus-visible rings.'],
                    ],
                ],
            ];

            $createdPosts = [];

            foreach ($threadSpecs as $index => $spec) {
                $thread = new Thread([
                    'category_id' => $categories[$spec['category']]->id,
                    'user_id' => $spec['author']->id,
                    'title' => $spec['title'],
                    'slug' => $spec['slug'],
                    'last_posted_at' => now()->subHours(count($threadSpecs) - $index),
                ]);
                $thread->is_pinned = $spec['pinned'];
                $thread->is_locked = $spec['locked'];
                $thread->views_count = 40 + ($index * 23);
                $thread->save();

                $openingPost = Post::create([
                    'thread_id' => $thread->id,
                    'user_id' => $spec['author']->id,
                    'body' => $spec['opening'],
                    'is_opening' => true,
                ]);

                $thread->attachOpeningPost($openingPost);
                $createdPosts[] = $openingPost;

                $replyCount = 0;
                foreach ($spec['replies'] as $replySpec) {
                    $replyPost = Post::create([
                        'thread_id' => $thread->id,
                        'user_id' => $replySpec['user']->id,
                        'body' => $replySpec['body'],
                        'is_opening' => false,
                    ]);
                    $createdPosts[] = $replyPost;
                    $replyCount++;

                    if ($replyCount === 1) {
                        Comment::create([
                            'post_id' => $replyPost->id,
                            'user_id' => $spec['author']->id,
                            'body' => 'Appreciate the perspective on this!',
                        ]);
                    }
                }

                $thread->posts_count = 1 + $replyCount;
                $thread->save();
            }

            // Seed votes cleanly and synchronize cached post scores.
            foreach ($createdPosts as $idx => $post) {
                $voters = $members->reject(fn (User $u) => $u->id === $post->user_id)->take(3);
                $score = 0;

                foreach ($voters as $voterIdx => $voter) {
                    $value = ($idx % 4 === 3 && $voterIdx === 2) ? -1 : 1;
                    Vote::create([
                        'post_id' => $post->id,
                        'user_id' => $voter->id,
                        'value' => $value,
                    ]);
                    $score += $value;
                }

                $post->score = $score;
                $post->save();
            }

            // Seed sample open and resolved reports + audit log entries.
            $firstReply = Post::query()->where('is_opening', false)->firstOrFail();
            $firstReply->load('thread');

            $openReport = Report::create([
                'reporter_id' => $members[2]->id,
                'category_id' => $firstReply->thread->category_id,
                'reportable_type' => Post::class,
                'reportable_id' => $firstReply->id,
                'reason' => 'Needs clarification',
                'details' => 'Example open report for moderation queue seeding.',
            ]);

            $pinnedThread = Thread::query()->where('is_pinned', true)->firstOrFail();

            ModerationLog::create([
                'moderator_id' => $modGeneral->id,
                'category_id' => $pinnedThread->category_id,
                'subject_type' => Thread::class,
                'subject_id' => $pinnedThread->id,
                'action' => ModerationAction::ThreadPinned,
                'reason' => 'Pinned welcome guidelines for all new members.',
                'metadata' => ['thread_slug' => $pinnedThread->slug],
            ]);

            $resolvedReport = Report::create([
                'reporter_id' => $members[1]->id,
                'category_id' => $categories['design']->id,
                'reportable_type' => Thread::class,
                'reportable_id' => Thread::query()->where('category_id', $categories['design']->id)->firstOrFail()->id,
                'reason' => 'Duplicate topic check',
                'details' => 'Verified thread adds new points.',
            ]);
            $resolvedReport->status = ReportStatus::Dismissed;
            $resolvedReport->resolved_by = $modDesign->id;
            $resolvedReport->resolution_note = 'Confirmed unique discussion topic.';
            $resolvedReport->resolved_at = now()->subHour();
            $resolvedReport->save();

            ModerationLog::create([
                'moderator_id' => $modDesign->id,
                'category_id' => $categories['design']->id,
                'subject_type' => Report::class,
                'subject_id' => $resolvedReport->id,
                'action' => ModerationAction::ReportDismissed,
                'reason' => 'Confirmed unique discussion topic.',
                'metadata' => ['report_id' => $resolvedReport->id],
            ]);

            // Seed one Laravel database notification row so notifications table is exercised.
            DB::table('notifications')->insert([
                'id' => (string) Str::uuid(),
                'type' => 'App\\Notifications\\ThreadRepliedNotification',
                'notifiable_type' => User::class,
                'notifiable_id' => $members[0]->id,
                'data' => json_encode([
                    'thread_id' => $firstReply->thread_id,
                    'message' => 'New reply posted in Engineering.',
                ], JSON_THROW_ON_ERROR),
                'read_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    private function upsertUser(
        string $email,
        string $name,
        string $username,
        UserRole $role,
        string $bio,
        string $hashedPassword
    ): User {
        $user = User::query()->where('email', $email)->first();

        if (! $user) {
            $user = new User([
                'name' => $name,
                'username' => $username,
                'email' => $email,
                'password' => $hashedPassword,
                'bio' => $bio,
            ]);
            $user->email_verified_at = now();
        }

        $user->role = $role;
        $user->save();

        return $user;
    }
}
