<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Post;
use App\Models\Thread;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Thread>
 */
class ThreadFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = rtrim(fake()->sentence(6), '.');

        return [
            'category_id' => Category::factory(),
            'user_id' => User::factory(),
            'title' => $title,
            'slug' => Str::slug($title).'-'.Str::lower(Str::random(6)),
            'is_pinned' => false,
            'is_locked' => false,
            'is_hidden' => false,
            'posts_count' => 1,
            'views_count' => fake()->numberBetween(1, 250),
            'last_posted_at' => now(),
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Thread $thread): void {
            if ($thread->opening_post_id === null) {
                $opening = Post::factory()->opening()->create([
                    'thread_id' => $thread->id,
                    'user_id' => $thread->user_id,
                ]);

                $thread->attachOpeningPost($opening);
            }
        });
    }

    public function withoutOpeningPost(): static
    {
        $factory = $this->newInstance();
        $factory->afterCreating = collect();

        return $factory;
    }

    public function pinned(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_pinned' => true,
        ]);
    }

    public function locked(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_locked' => true,
        ]);
    }

    public function hidden(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_hidden' => true,
        ]);
    }
}
