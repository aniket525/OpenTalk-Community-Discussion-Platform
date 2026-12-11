<?php

use App\Models\Post;
use App\Services\SocialPostService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $service = app(SocialPostService::class);

        Post::query()
            ->orderBy('id')
            ->chunkById(100, function ($posts) use ($service): void {
                foreach ($posts as $post) {
                    $service->syncCommentsCount($post);
                }
            });
    }

    public function down(): void
    {
        // Non-destructive count synchronization migration.
    }
};
