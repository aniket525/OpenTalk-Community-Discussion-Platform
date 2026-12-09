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
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_active')->default(true)->index()->after('is_permanently_suspended');
            $table->timestamp('deactivated_at')->nullable()->after('is_active');
            $table->timestamp('deletion_requested_at')->nullable()->after('deactivated_at');
            $table->timestamp('onboarding_completed_at')->nullable()->after('deletion_requested_at');
            $table->string('google_id', 191)->nullable()->unique()->after('onboarding_completed_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['google_id']);
            $table->dropIndex(['is_active']);
            $table->dropColumn([
                'is_active',
                'deactivated_at',
                'deletion_requested_at',
                'onboarding_completed_at',
                'google_id',
            ]);
        });
    }
};
