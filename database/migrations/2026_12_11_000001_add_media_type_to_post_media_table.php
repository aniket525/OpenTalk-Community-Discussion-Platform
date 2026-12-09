<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('post_media', function (Blueprint $table): void {
            $table->string('media_type', 16)->default('image')->after('path');
            $table->string('original_name', 255)->nullable()->after('media_type');
            $table->index('media_type');
        });
    }

    public function down(): void
    {
        Schema::table('post_media', function (Blueprint $table): void {
            $table->dropIndex(['media_type']);
            $table->dropColumn(['media_type', 'original_name']);
        });
    }
};
