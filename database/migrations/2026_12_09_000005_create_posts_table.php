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
        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('thread_id')->constrained('threads')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->longText('body');
            $table->boolean('is_opening')->default(false);
            $table->boolean('is_hidden')->default(false);
            $table->integer('score')->default(0);
            $table->timestamp('edited_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['thread_id', 'is_hidden', 'created_at']);
            $table->index(['thread_id', 'is_opening']);
            $table->index(['user_id', 'created_at']);
            $table->index('deleted_at');
        });

        Schema::table('threads', function (Blueprint $table) {
            $table->unique('opening_post_id');
            $table->foreign('opening_post_id')
                ->references('id')
                ->on('posts')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('threads', function (Blueprint $table) {
            $table->dropForeign(['opening_post_id']);
            $table->dropUnique(['opening_post_id']);
        });

        Schema::dropIfExists('posts');
    }
};
