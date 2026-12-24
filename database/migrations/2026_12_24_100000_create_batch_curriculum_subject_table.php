<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A batch can be taught to several classes at once, e.g. CAIE O Level
     * Physics together with Pearson IGCSE Physics. A curriculum subject
     * already implies its grade and board, so linking those is enough.
     *
     * batches.grade_id / curriculum_subject_id stay as the batch's main class.
     */
    public function up(): void
    {
        Schema::create('batch_curriculum_subject', function (Blueprint $table) {
            $table->id();
            $this->idColumnLike($table, 'batch_id', 'batches');
            $table->foreign('batch_id')->references('id')->on('batches')->cascadeOnDelete();
            $this->idColumnLike($table, 'curriculum_subject_id', 'curriculum_subjects');
            $table->foreign('curriculum_subject_id')->references('id')->on('curriculum_subjects')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['batch_id', 'curriculum_subject_id']);
        });

        // Existing batches start with the one class they already have.
        DB::table('batch_curriculum_subject')->insertUsing(
            ['batch_id', 'curriculum_subject_id'],
            DB::table('batches')
                ->whereIn('curriculum_subject_id', DB::table('curriculum_subjects')->select('id'))
                ->select('id', 'curriculum_subject_id')
        );
    }

    /**
     * Older tables were created by hand, and their id type differs between
     * environments (INT locally, BIGINT UNSIGNED in production) - declare the
     * foreign key column to match whatever the referenced id really is.
     */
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
        Schema::dropIfExists('batch_curriculum_subject');
    }
};
