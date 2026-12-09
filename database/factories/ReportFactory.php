<?php

namespace Database\Factories;

use App\Enums\ReportStatus;
use App\Models\Category;
use App\Models\Post;
use App\Models\Report;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Report>
 */
class ReportFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reporter_id' => User::factory(),
            'category_id' => Category::factory(),
            'reportable_type' => Post::class,
            'reportable_id' => Post::factory(),
            'reason' => 'Off-topic or spam',
            'details' => fake()->sentence(10),
            'status' => ReportStatus::Open,
            'resolved_by' => null,
            'resolution_note' => null,
            'resolved_at' => null,
        ];
    }

    public function resolved(?User $moderator = null): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ReportStatus::Resolved,
            'resolved_by' => $moderator?->id ?? User::factory()->moderator(),
            'resolution_note' => 'Reviewed and handled per community guidelines.',
            'resolved_at' => now(),
        ]);
    }

    public function dismissed(?User $moderator = null): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ReportStatus::Dismissed,
            'resolved_by' => $moderator?->id ?? User::factory()->moderator(),
            'resolution_note' => 'No policy violation found.',
            'resolved_at' => now(),
        ]);
    }
}
