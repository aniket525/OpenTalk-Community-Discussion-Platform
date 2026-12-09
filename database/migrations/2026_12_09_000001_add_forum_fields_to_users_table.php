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
            $table->string('username', 32)->nullable()->after('name');
            $table->string('role', 20)->default('member')->index()->after('email_verified_at');
            $table->text('bio')->nullable()->after('role');
            $table->timestamp('suspended_until')->nullable()->index()->after('bio');
            $table->string('suspended_reason', 255)->nullable()->after('suspended_until');
            $table->timestamp('last_active_at')->nullable()->after('suspended_reason');

            $table->unique('username');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropIndex(['role']);
            $table->dropIndex(['suspended_until']);
            $table->dropColumn([
                'username',
                'role',
                'bio',
                'suspended_until',
                'suspended_reason',
                'last_active_at',
            ]);
        });
    }
};
