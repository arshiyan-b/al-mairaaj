<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A live class can be shared by up to two batches. The link lives only on
     * the batch side (batch_live_class pivot) - live_classes no longer keeps a
     * batch_id of its own.
     */
    public function up(): void
    {
        Schema::create('batch_live_class', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('batches')->cascadeOnDelete();
            $table->foreignId('live_class_id')->constrained('live_classes')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['batch_id', 'live_class_id']);
        });

        if (! Schema::hasColumn('live_classes', 'batch_id')) {
            return;
        }

        // Move every existing class's batch into the pivot. Classes pointing
        // at a batch that has since been deleted have nothing to link to.
        DB::table('batch_live_class')->insertUsing(
            ['batch_id', 'live_class_id', 'created_at', 'updated_at'],
            DB::table('live_classes')
                ->whereNotNull('batch_id')
                ->whereIn('batch_id', DB::table('batches')->select('id'))
                ->select('batch_id', 'id', DB::raw('NOW()'), DB::raw('NOW()'))
        );

        $hasForeignKey = collect(Schema::getForeignKeys('live_classes'))
            ->contains(fn ($fk) => $fk['columns'] === ['batch_id']);

        Schema::table('live_classes', function (Blueprint $table) use ($hasForeignKey) {
            if ($hasForeignKey) {
                $table->dropForeign(['batch_id']);
            }
            $table->dropColumn('batch_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('live_classes', function (Blueprint $table) {
            $table->foreignId('batch_id')->nullable()->after('id')->constrained('batches')->nullOnDelete();
        });

        // Restore each class's first batch.
        DB::statement('
            UPDATE live_classes
            SET batch_id = (
                SELECT batch_id FROM batch_live_class
                WHERE batch_live_class.live_class_id = live_classes.id
                ORDER BY batch_live_class.id
                LIMIT 1
            )
        ');

        Schema::dropIfExists('batch_live_class');
    }
};
