<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * How a batch charges: 'class' (joining is free, each class is paid for
     * separately, as every batch worked until now) or 'batch' (its price is
     * paid once on joining and covers all its classes).
     */
    public function up(): void
    {
        Schema::table('batches', function (Blueprint $table) {
            $table->string('charge_per', 10)->default('class');
        });
    }

    public function down(): void
    {
        Schema::table('batches', function (Blueprint $table) {
            $table->dropColumn('charge_per');
        });
    }
};
