<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $table): void {
            $table->index(
                ['notifiable_type', 'notifiable_id', 'read_at', 'created_at'],
                'notifications_notifiable_read_created_idx'
            );
        });

        Schema::table('messages', function (Blueprint $table): void {
            $table->index(
                ['conversation_id', 'read_at', 'sender_id'],
                'messages_conv_read_sender_idx'
            );
        });

        Schema::table('group_members', function (Blueprint $table): void {
            $table->index(['user_id', 'status', 'group_id'], 'group_members_user_status_group_idx');
            $table->index(['group_id', 'status'], 'group_members_group_status_idx');
        });

        Schema::table('posts', function (Blueprint $table): void {
            $table->index(['visibility', 'is_hidden', 'created_at'], 'posts_visibility_hidden_created_idx');
            $table->index(['group_id', 'is_hidden', 'is_pinned', 'created_at'], 'posts_group_feed_idx');
        });

        Schema::table('reports', function (Blueprint $table): void {
            $table->index(
                ['reporter_id', 'reportable_type', 'reportable_id', 'status'],
                'reports_duplicate_open_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::table('reports', function (Blueprint $table): void {
            $table->dropIndex('reports_duplicate_open_idx');
        });

        Schema::table('posts', function (Blueprint $table): void {
            $table->dropIndex('posts_visibility_hidden_created_idx');
            $table->dropIndex('posts_group_feed_idx');
        });

        Schema::table('group_members', function (Blueprint $table): void {
            $table->dropIndex('group_members_user_status_group_idx');
            $table->dropIndex('group_members_group_status_idx');
        });

        Schema::table('messages', function (Blueprint $table): void {
            $table->dropIndex('messages_conv_read_sender_idx');
        });

        Schema::table('notifications', function (Blueprint $table): void {
            $table->dropIndex('notifications_notifiable_read_created_idx');
        });
    }
};
