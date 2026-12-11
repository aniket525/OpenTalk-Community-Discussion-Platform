<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('comments', function (Blueprint $table): void {
            $table->unsignedInteger('likes_count')->default(0)->after('is_hidden');
            $table->unsignedInteger('dislikes_count')->default(0)->after('likes_count');
            $table->index(['post_id', 'parent_id', 'is_hidden', 'created_at'], 'comments_post_parent_hidden_created_idx');
        });

        Schema::create('comment_votes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('comment_id')->constrained('comments')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->tinyInteger('vote_type');
            $table->timestamps();

            $table->unique(['comment_id', 'user_id']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comment_votes');

        Schema::table('comments', function (Blueprint $table): void {
            $table->dropIndex('comments_post_parent_hidden_created_idx');
            $table->dropColumn(['likes_count', 'dislikes_count']);
        });
    }
};
