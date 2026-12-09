<?php

namespace Database\Factories;

use App\Enums\ModerationAction;
use App\Models\Category;
use App\Models\ModerationLog;
use App\Models\Thread;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ModerationLog>
 */
class ModerationLogFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'moderator_id' => User::factory()->moderator(),
            'category_id' => Category::factory(),
            'subject_type' => Thread::class,
            'subject_id' => Thread::factory(),
            'action' => ModerationAction::ThreadPinned,
            'reason' => fake()->sentence(8),
            'metadata' => ['source' => 'moderation_queue'],
        ];
    }
}
