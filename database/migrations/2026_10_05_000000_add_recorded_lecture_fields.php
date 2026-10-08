<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Recorded lectures:
     *  - teachers.can_create_courses: admin-granted right to create courses
     *    and upload lectures from the teacher portal.
     *  - courses are tied to a curriculum subject and carry the teacher's
     *    pay-per-minute rate (separate from what students are charged).
     *  - course_videos can be stored on the local server's private disk
     *    ("local" provider) and are streamed through an auth-checked route.
     */
    public function up(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            if (! Schema::hasColumn('teachers', 'can_create_courses')) {
                $table->boolean('can_create_courses')->default(false)->after('status');
            }
        });

        Schema::table('courses', function (Blueprint $table) {
            if (! Schema::hasColumn('courses', 'curriculum_subject_id')) {
                $this->idColumnLike($table, 'curriculum_subject_id', 'curriculum_subjects')->nullable()->after('subject_id');
                $table->foreign('curriculum_subject_id')->references('id')->on('curriculum_subjects')->nullOnDelete();
            }
            if (! Schema::hasColumn('courses', 'teacher_pay_per_minute')) {
                $table->decimal('teacher_pay_per_minute', 10, 2)->default(0)->after('per_minute_cost');
            }
            if (! Schema::hasColumn('courses', 'created_by')) {
                $table->foreignId('created_by')->nullable()->after('status')
                    ->constrained('users')->nullOnDelete();
            }
        });

        // Courses are now picked by curriculum subject, so the old generic
        // subject is optional.
        $subjectColumn = collect(Schema::getColumns('courses'))->firstWhere('name', 'subject_id');
        if ($subjectColumn && ! $subjectColumn['nullable']) {
            DB::statement("ALTER TABLE courses MODIFY subject_id {$subjectColumn['type']} NULL");
        }

        // "local" is a new provider value - widen the column if it was an enum.
        if (Schema::getColumnType('course_videos', 'video_provider') === 'enum') {
            Schema::table('course_videos', function (Blueprint $table) {
                $table->string('video_provider', 20)->change();
            });
        }

        Schema::table('course_videos', function (Blueprint $table) {
            if (! Schema::hasColumn('course_videos', 'original_filename')) {
                $table->string('original_filename')->nullable()->after('video_id');
            }
            if (! Schema::hasColumn('course_videos', 'file_size')) {
                $table->unsignedBigInteger('file_size')->nullable()->after('original_filename');
            }
        });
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
        Schema::table('course_videos', function (Blueprint $table) {
            $table->dropColumn(['original_filename', 'file_size']);
        });

        Schema::table('courses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropConstrainedForeignId('curriculum_subject_id');
            $table->dropColumn('teacher_pay_per_minute');
        });

        Schema::table('teachers', function (Blueprint $table) {
            $table->dropColumn('can_create_courses');
        });
    }
};
