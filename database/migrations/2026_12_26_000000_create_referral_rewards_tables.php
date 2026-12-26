<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * referral_settings holds a single row that admins edit. started_at is
     * when rewards launched: friends who joined before it only count while
     * include_past is on. referral_rewards has one row per rewarded friend.
     */
    public function up(): void
    {
        Schema::create('referral_settings', function (Blueprint $table) {
            $table->id();
            $table->decimal('reward_amount', 10, 2)->default(1000);
            $table->unsignedInteger('max_rewards')->default(3);
            $table->boolean('include_past')->default(false);
            $table->timestamp('started_at')->nullable();
            $table->timestamps();
        });
        DB::table('referral_settings')->insert(['started_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

        Schema::create('referral_rewards', function (Blueprint $table) {
            $table->id();
            $this->idColumnLike($table, 'referrer_id', 'students');
            $table->foreign('referrer_id')->references('id')->on('students')->cascadeOnDelete();
            // Unique, so a friend can never be rewarded twice.
            $this->idColumnLike($table, 'friend_id', 'students')->unique();
            $table->foreign('friend_id')->references('id')->on('students')->cascadeOnDelete();
            $table->decimal('amount', 10, 2);
            $table->timestamps();
        });
    }

    /** The core tables' id type differs between environments; match whatever it is. */
    private function idColumnLike(Blueprint $table, string $column, string $referencedTable)
    {
        $id = collect(Schema::getColumns($referencedTable))->firstWhere('name', 'id');
        $unsigned = str_contains($id['type'], 'unsigned');

        return $id['type_name'] === 'bigint'
            ? $table->bigInteger($column, false, $unsigned)
            : $table->integer($column, false, $unsigned);
    }

    public function down(): void
    {
        Schema::dropIfExists('referral_rewards');
        Schema::dropIfExists('referral_settings');
    }
};
