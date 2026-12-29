<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A free class costs nothing whatever its price says, and is open to
     * students who haven't paid for its batch. The price is kept, so the
     * class can be charged for again.
     */
    public function up(): void
    {
        Schema::table('live_classes', function (Blueprint $table) {
            $table->boolean('is_free')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('live_classes', fn (Blueprint $table) => $table->dropColumn('is_free'));
    }
};
