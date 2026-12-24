<?php

namespace Tests\Feature;

use App\Models\Board;
use App\Models\CurriculumSubject;
use App\Models\Grade;
use App\Models\Role;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The core tables predate the migrations, so they can't be migrated from
 * scratch. This builds the few that these tests need in an in-memory SQLite
 * database - never the one in .env - and runs the real new migrations on top.
 */
trait UsesTestSchema
{
    protected function setUpSchema(): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
        ]);
        DB::purge('sqlite');

        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('slug');
            $t->timestamps();
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email');
            $t->string('password');
            $t->timestamp('email_verified_at')->nullable();
            $t->unsignedBigInteger('role_id');
            $t->rememberToken();
            $t->timestamps();
        });
        Schema::create('students', function (Blueprint $t) {
            $t->id();
            foreach (['first_name', 'middle_name', 'last_name', 'father_name', 'phone_number', 'whatsapp_number', 'email'] as $c) {
                $t->string($c)->nullable();
            }
            $t->boolean('otp_verified')->default(false);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->timestamps();
        });
        Schema::create('student_user_otps', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('student_id');
            foreach (['email', 'password', 'otp', 'status', 'type'] as $c) {
                $t->string($c)->nullable();
            }
            $t->timestamp('expires_at')->nullable();
            $t->timestamps();
        });
        Schema::create('teachers', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->unsignedBigInteger('application_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('status')->default('active');
            $t->timestamps();
        });
        Schema::create('teacher_profiles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('teacher_id');
            $t->string('picture')->nullable();
            $t->timestamps();
        });
        Schema::create('teacher_applications', fn (Blueprint $t) => $t->id());
        Schema::create('teacher_docs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('application_id');
        });
        Schema::create('allowed_classes', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('teacher_id');
            $t->json('curriculum_subject_ids')->nullable();
        });

        // A student from before referral codes existed.
        DB::table('students')->insert(['first_name' => 'Early', 'last_name' => 'Bird', 'email' => 'early@example.test', 'otp_verified' => 1]);

        foreach (['2026_12_24_000000_add_referral_codes_to_students', '2026_12_24_000001_create_chat_tables'] as $file) {
            (require database_path("migrations/{$file}.php"))->up();
        }

        foreach (['admin', 'teacher', 'student'] as $slug) {
            Role::create(['name' => ucfirst($slug), 'slug' => $slug]);
        }
    }

    /** Boards, grades, classes and batches; call after setUpSchema(). */
    protected function setUpBatchSchema(): void
    {
        foreach (['boards', 'grades', 'curriculum_subjects', 'batches'] as $name) {
            Schema::create($name, function (Blueprint $t) use ($name) {
                $t->id();
                foreach (['name', 'slug', 'code', 'title', 'description', 'status', 'start_date', 'end_date'] as $c) {
                    $t->string($c)->nullable();
                }
                foreach (['board_id', 'grade_id', 'teacher_id', 'curriculum_subject_id', 'total_classes', 'price'] as $c) {
                    if ("{$c}s" !== $name) {
                        $t->unsignedBigInteger($c)->nullable();
                    }
                }
                $t->timestamps();
            });
        }
    }

    protected function makeSubject(string $board, string $grade, string $code): CurriculumSubject
    {
        $board = Board::create(['name' => $board, 'slug' => str($board)->slug()]);
        $grade = Grade::create(['board_id' => $board->id, 'name' => $grade, 'slug' => str($grade)->slug()]);

        return CurriculumSubject::create(['grade_id' => $grade->id, 'code' => $code, 'name' => 'Physics']);
    }

    protected function makeUser(string $role, string $name): User
    {
        static $n = 0;

        return User::create([
            'name' => $name,
            'email' => $role.(++$n).'@example.test',
            'password' => 'secret',
            'role_id' => Role::where('slug', $role)->value('id'),
        ]);
    }

    protected function makeStudent(string $first = 'Ayesha', string $last = 'Khan'): Student
    {
        $user = $this->makeUser('student', "{$first} {$last}");

        return Student::create([
            'first_name' => $first, 'last_name' => $last, 'email' => $user->email,
            'otp_verified' => 1, 'user_id' => $user->id,
        ]);
    }

    protected function makeTeacher(string $name = 'Sir Bilal'): Teacher
    {
        return Teacher::create(['name' => $name, 'user_id' => $this->makeUser('teacher', $name)->id]);
    }
}
