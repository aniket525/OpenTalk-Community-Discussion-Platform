<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Community;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    /**
     * Seed the default OpenTalk discussion categories.
     */
    public function run(): void
    {
        $categories = [
            [
                'name' => 'General',
                'slug' => 'general',
                'description' => 'Open community discussions, introductions, and everyday conversations.',
                'color' => '#0a99ff',
                'sort_order' => 1,
            ],
            [
                'name' => 'Engineering',
                'slug' => 'engineering',
                'description' => 'Architecture, backend systems, databases, and developer tooling.',
                'color' => '#1e78d6',
                'sort_order' => 2,
            ],
            [
                'name' => 'Design',
                'slug' => 'design',
                'description' => 'Typography, interface clarity, accessibility, and product craft.',
                'color' => '#148f8b',
                'sort_order' => 3,
            ],
            [
                'name' => 'Community',
                'slug' => 'community',
                'description' => 'Events, member showcases, and local meetups.',
                'color' => '#4f63d2',
                'sort_order' => 4,
            ],
            [
                'name' => 'Feedback',
                'slug' => 'feedback',
                'description' => 'Feature proposals, bug reports, and platform improvements for OpenTalk.',
                'color' => '#2b82c9',
                'sort_order' => 5,
            ],
        ];

        foreach ($categories as $category) {
            $record = Category::query()->updateOrCreate(
                ['slug' => $category['slug']],
                [
                    'name' => $category['name'],
                    'description' => $category['description'],
                    'color' => $category['color'],
                    'sort_order' => $category['sort_order'],
                    'is_active' => true,
                ]
            );

            Community::query()->updateOrCreate(
                ['category_id' => $record->id],
                [
                    'name' => $record->name,
                    'slug' => $record->slug,
                    'description' => $record->description,
                    'icon_color' => $record->color,
                    'is_active' => true,
                ]
            );
        }
    }
}
