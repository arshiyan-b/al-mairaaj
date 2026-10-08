<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per "play" of a recorded lecture by a student. The student is
     * charged for a 30-second block as soon as playback starts and then for
     * each further 30 seconds watched; totals accumulate here and on a single
     * wallet transaction per session.
     */
    public function up(): void
    {
        Schema::create('lecture_watch_sessions', function (Blueprint $table) {
            $table->id();
            $table->uuid('token')->unique();
            $this->idColumnLike($table, 'student_id', 'students');
            $table->foreign('student_id')->references('id')->on('students')->cascadeOnDelete();
            $table->foreignId('course_video_id')->constrained('course_videos')->cascadeOnDelete();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $this->idColumnLike($table, 'teacher_id', 'teachers')->nullable();
            $table->foreign('teacher_id')->references('id')->on('teachers')->nullOnDelete();

            // Rates are frozen at session start so a mid-session price change
            // can't affect what this viewing costs.
            $table->decimal('per_minute_cost', 10, 2)->default(0);
            $table->decimal('teacher_pay_per_minute', 10, 2)->default(0);

            $table->unsignedInteger('blocks_charged')->default(0);
            $table->decimal('amount_charged', 12, 2)->default(0);
            $table->decimal('teacher_earned', 12, 2)->default(0);

            $table->unsignedBigInteger('student_transaction_id')->nullable();
            $table->unsignedBigInteger('teacher_transaction_id')->nullable();

            $table->string('status', 20)->default('active'); // active | ended
            $table->timestamp('last_charged_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->index(['student_id', 'course_video_id', 'status']);
        });

        // Lecture charges use a new transaction type ("recorded_lecture") -
        // widen the column if it was created as an enum.
        foreach (['student_wallet_transactions', 'teacher_wallet_transactions'] as $tableName) {
            if (Schema::hasTable($tableName)
                && Schema::hasColumn($tableName, 'type')
                && Schema::getColumnType($tableName, 'type') === 'enum') {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->string('type', 50)->change();
                });
            }
        }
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
        Schema::dropIfExists('lecture_watch_sessions');
    }
};
