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
        Schema::create('user_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('avatar_path', 255)->nullable();
            $table->string('cover_path', 255)->nullable();
            $table->string('location', 120)->nullable();
            $table->string('website', 255)->nullable();
            $table->string('education', 180)->nullable();
            $table->string('profession', 180)->nullable();
            $table->date('birth_date')->nullable();
            $table->timestamps();
        });

        Schema::create('profile_roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('role_key', 50);
            $table->timestamps();

            $table->unique(['user_id', 'role_key']);
            $table->index('role_key');
        });

        Schema::create('user_interests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 64);
            $table->timestamps();

            $table->unique(['user_id', 'name']);
            $table->index('name');
        });

        Schema::create('user_skills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 64);
            $table->timestamps();

            $table->unique(['user_id', 'name']);
        });

        Schema::create('profile_privacy_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->boolean('is_private')->default(false);
            $table->boolean('require_follow_approval')->default(false);
            $table->string('profile_visibility', 20)->default('public');
            $table->string('activity_visibility', 20)->default('public');
            $table->string('likes_visibility', 20)->default('public');
            $table->string('message_permission', 20)->default('everyone');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('profile_privacy_settings');
        Schema::dropIfExists('user_skills');
        Schema::dropIfExists('user_interests');
        Schema::dropIfExists('profile_roles');
        Schema::dropIfExists('user_profiles');
    }
};
