<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropForeign(['thread_id']);
        });

        Schema::table('posts', function (Blueprint $table) {
            $table->unsignedBigInteger('thread_id')->nullable()->change();
            $table->foreign('thread_id')->references('id')->on('threads')->cascadeOnDelete();

            $table->foreignId('parent_id')->nullable()->after('thread_id')->constrained('posts')->nullOnDelete();
            $table->foreignId('quoted_post_id')->nullable()->after('parent_id')->constrained('posts')->nullOnDelete();
            $table->foreignId('community_id')->nullable()->after('quoted_post_id')->constrained('communities')->nullOnDelete();
            $table->foreignId('group_id')->nullable()->after('community_id')->constrained('groups')->nullOnDelete();

            $table->string('visibility', 24)->default('public')->index()->after('is_hidden');
            $table->boolean('is_pinned')->default(false)->after('visibility');
            $table->unsignedInteger('likes_count')->default(0)->after('score');
            $table->unsignedInteger('reposts_count')->default(0)->after('likes_count');
            $table->unsignedInteger('comments_count')->default(0)->after('reposts_count');

            $table->index(['created_at', 'is_hidden']);
            $table->index(['community_id', 'created_at']);
            $table->index(['group_id', 'created_at']);
            $table->index(['parent_id', 'created_at']);
        });

        Schema::create('post_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained('posts')->cascadeOnDelete();
            $table->string('disk', 32)->default('public');
            $table->string('path', 255);
            $table->string('mime_type', 64);
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->string('alt_text', 255)->nullable();
            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['post_id', 'sort_order']);
        });

        Schema::table('comments', function (Blueprint $table) {
            $table->foreignId('parent_id')->nullable()->after('post_id')->constrained('comments')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('comments', function (Blueprint $table) {
            $table->dropForeign(['parent_id']);
            $table->dropColumn('parent_id');
        });

        Schema::dropIfExists('post_media');

        Schema::table('posts', function (Blueprint $table) {
            $table->dropIndex(['created_at', 'is_hidden']);
            $table->dropIndex(['community_id', 'created_at']);
            $table->dropIndex(['group_id', 'created_at']);
            $table->dropIndex(['parent_id', 'created_at']);
            $table->dropIndex(['visibility']);

            $table->dropForeign(['parent_id']);
            $table->dropForeign(['quoted_post_id']);
            $table->dropForeign(['community_id']);
            $table->dropForeign(['group_id']);
            $table->dropForeign(['thread_id']);

            $table->dropColumn([
                'parent_id',
                'quoted_post_id',
                'community_id',
                'group_id',
                'visibility',
                'is_pinned',
                'likes_count',
                'reposts_count',
                'comments_count',
            ]);

            $table->unsignedBigInteger('thread_id')->nullable(false)->change();
            $table->foreign('thread_id')->references('id')->on('threads')->cascadeOnDelete();
        });
    }
};
