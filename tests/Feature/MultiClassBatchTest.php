<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Board;
use App\Models\CurriculumSubject;
use App\Models\Grade;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MultiClassBatchTest extends TestCase
{
    use UsesTestSchema;

    private CurriculumSubject $oLevel;
    private CurriculumSubject $igcse;
    private $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSchema();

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

        $this->oLevel = $this->subject('CAIE', 'O Level', '5054');
        $this->igcse = $this->subject('Pearson', 'IGCSE', '4PH1');
        $this->teacher = $this->makeTeacher();
        $this->allow([$this->oLevel->id, $this->igcse->id]);

        // A batch from before batches could have several classes.
        DB::table('batches')->insert(['title' => 'Old', 'grade_id' => $this->oLevel->grade_id, 'curriculum_subject_id' => $this->oLevel->id, 'teacher_id' => $this->teacher->id]);
        (require database_path('migrations/2026_12_24_100000_create_batch_curriculum_subject_table.php'))->up();

        $this->actingAs($this->makeUser('admin', 'Admin'));
    }

    private function subject(string $board, string $grade, string $code): CurriculumSubject
    {
        $board = Board::create(['name' => $board, 'slug' => str($board)->slug()]);
        $grade = Grade::create(['board_id' => $board->id, 'name' => $grade, 'slug' => str($grade)->slug()]);

        return CurriculumSubject::create(['grade_id' => $grade->id, 'code' => $code, 'name' => 'Physics']);
    }

    private function allow(array $ids): void
    {
        DB::table('allowed_classes')->delete();
        DB::table('allowed_classes')->insert(['teacher_id' => $this->teacher->id, 'curriculum_subject_ids' => json_encode($ids)]);
    }

    private function form(array $subjectIds): array
    {
        return [
            'curriculum_subject_ids' => $subjectIds, 'teacher_id' => $this->teacher->id, 'title' => 'Joint Physics',
            'start_date' => '2027-01-01', 'end_date' => '2027-03-01', 'total_classes' => 10, 'price' => 100,
        ];
    }

    public function test_existing_batches_keep_their_class(): void
    {
        $this->assertSame([$this->oLevel->id], Batch::first()->curriculumSubjects->modelKeys());
    }

    public function test_one_batch_shows_up_under_every_class_it_is_for(): void
    {
        $this->post('/admin/live_class_batches/caie/o-level/store', $this->form([$this->oLevel->id, $this->igcse->id]))
            ->assertSessionHasNoErrors()->assertRedirect();

        $batch = Batch::where('title', 'Joint Physics')->first();
        $this->assertSame($this->oLevel->id, $batch->curriculum_subject_id);
        $this->assertTrue(Batch::forGrade($this->oLevel->grade_id)->whereKey($batch->id)->exists());
        $this->assertSame([$batch->id], Batch::forGrade($this->igcse->grade_id)->pluck('id')->all());

        $this->actingAs($this->teacher->user)->getJson('/api/teacher/live-class-batches-data/pearson/igcse')
            ->assertOk()->assertJsonPath('batches.0.title', 'Joint Physics')->assertJsonCount(2, 'batches.0.curriculum_subjects');
    }

    public function test_dropping_the_main_class_moves_the_batch(): void
    {
        $this->post('/admin/live_class_batches/caie/o-level/store', $this->form([$this->oLevel->id, $this->igcse->id]));
        $batch = Batch::where('title', 'Joint Physics')->first();

        $this->put("/admin/live_class_batches/caie/o-level/{$batch->id}", $this->form([$this->igcse->id]))
            ->assertRedirect('/admin/live_class_batches/pearson/igcse');

        $this->assertSame($this->igcse->grade_id, $batch->fresh()->grade_id);
        $this->assertFalse(Batch::forGrade($this->oLevel->grade_id)->whereKey($batch->id)->exists());
    }

    public function test_invalid_choices_are_rejected(): void
    {
        $url = '/admin/live_class_batches/caie/o-level/store';

        $this->post($url, $this->form([]))->assertSessionHasErrors('curriculum_subject_ids');
        $this->post($url, $this->form([$this->igcse->id]))->assertSessionHasErrors('curriculum_subject_ids');

        $this->allow([$this->oLevel->id]);
        $this->post($url, $this->form([$this->oLevel->id, $this->igcse->id]))->assertSessionHasErrors('teacher_id');
        $this->assertSame(1, Batch::count());
    }
}
