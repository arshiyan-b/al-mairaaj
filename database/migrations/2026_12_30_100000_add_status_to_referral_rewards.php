<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Rewards now wait for an admin's approval before the money is added to
     * the wallet. Every reward so far was paid at once, hence the default.
     */
    public function up(): void
    {
        Schema::table('referral_rewards', function (Blueprint $table) {
            $table->string('status', 20)->default('approved'); // pending, approved
            $table->timestamp('approved_at')->nullable();
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::table('referral_rewards', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropColumn(['status', 'approved_at']);
        });
    }
};
