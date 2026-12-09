<?php

namespace Database\Factories;

use App\Models\Post;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vote>
 */
class VoteFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'post_id' => Post::factory(),
            'user_id' => User::factory(),
            'value' => 1,
        ];
    }

    public function upvote(): static
    {
        return $this->state(fn (array $attributes) => [
            'value' => 1,
        ]);
    }

    public function downvote(): static
    {
        return $this->state(fn (array $attributes) => [
            'value' => -1,
        ]);
    }
}
