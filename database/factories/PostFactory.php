<?php

namespace Database\Factories;

use App\Models\Post;
use App\Models\Thread;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Post>
 */
class PostFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'thread_id' => Thread::factory()->withoutOpeningPost(),
            'user_id' => User::factory(),
            'body' => fake()->paragraphs(2, true),
            'is_opening' => false,
            'is_hidden' => false,
            'score' => 0,
            'edited_at' => null,
        ];
    }

    public function opening(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_opening' => true,
        ]);
    }

    public function hidden(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_hidden' => true,
        ]);
    }
}
