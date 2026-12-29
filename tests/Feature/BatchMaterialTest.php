<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\BatchEnrollment;
use App\Models\BatchMaterial;
use App\Models\LiveClass;
use App\Models\LiveClassEnrollment;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BatchMaterialTest extends TestCase
{
    use UsesTestSchema;

    private const MP4 = "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom";

    private Teacher $teacher;
    private Student $student;
    private Batch $batch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSchema();
        $this->setUpBatchSchema();
        (require database_path('migrations/2026_12_24_100000_create_batch_curriculum_subject_table.php'))->up();
        $this->setUpClassSchema();
        Storage::fake('private');
        $this->teacher = $this->makeTeacher();
        $this->student = $this->makeStudent();
        $this->batch = Batch::create(['title' => 'Physics', 'teacher_id' => $this->teacher->id]);
        $this->enroll($this->student, $this->batch);
    }

    private function begin(User $user, string $filename, int $size, string $title = 'Notes')
    {
        return $this->actingAs($user)->postJson("/api/batches/{$this->batch->id}/materials", compact('filename', 'size', 'title'));
    }

    private function piece(int $id, string $bytes, int $offset)
    {
        return $this->call('POST', "/api/batch-materials/{$id}/chunk", server: [
            'HTTP_ACCEPT' => 'application/json', 'HTTP_X_UPLOAD_OFFSET' => $offset, 'CONTENT_TYPE' => 'application/octet-stream',
        ], content: $bytes);
    }

    private function uploaded(string $filename, string $contents, string $title = 'Notes', ?User $by = null): BatchMaterial
    {
        $id = $this->begin($by ?? $this->teacher->user, $filename, strlen($contents), $title)->assertOk()->json('id');
        $this->piece($id, $contents, 0)->assertOk()->assertJson(['done' => true]);

        return BatchMaterial::findOrFail($id);
    }

    private function materials(User $user)
    {
        return $this->actingAs($user)->getJson("/api/batches/{$this->batch->id}/materials");
    }

    public function test_teacher_and_admin_uploads_reach_the_batchs_students(): void
    {
        $this->uploaded('Lecture 1.MP4', self::MP4.str_repeat('x', 500), 'Lecture 1');
        $this->uploaded('ch1.pdf', '%PDF-1.7 hello', 'Chapter 1: Forces/Motion', $this->makeUser('admin', 'Admin'));

        $list = $this->materials($this->student->user)->assertOk()
            ->assertJsonPath('materials.0.title', 'Chapter 1: Forces/Motion')->assertJsonPath('materials.0.type', 'document')
            ->assertJsonPath('materials.1.type', 'video')->assertJsonMissingPath('max_bytes')->assertJsonMissingPath('materials.0.uploaded_by');
        $this->getJson("/api/student/live-class-batch/{$this->batch->id}")->assertJsonPath('batch.materials_count', 2);

        // PDFs open in the browser or download under their title; videos can skip ahead.
        $pdf = $this->get($list->json('materials.0.url'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('inline', $pdf->headers->get('Content-Disposition'));
        $this->get($list->json('materials.0.url').'?download=1')->assertHeader('Content-Disposition', 'attachment; filename="Chapter 1 Forces Motion.pdf"');
        $this->get($list->json('materials.1.url'), ['Range' => 'bytes=10-19'])->assertStatus(206)->assertHeader('Content-Type', 'video/mp4');

        $this->materials($this->teacher->user)->assertJsonPath('materials.0.uploaded_by', 'Admin');
    }

    public function test_office_files_always_download(): void
    {
        $word = $this->uploaded('notes.docx', "PK\x03\x04 word", 'Week 1.docx');
        $response = $this->actingAs($this->student->user)->get(route('batch_materials.file', $word))->assertOk();
        $this->assertSame('attachment; filename="Week 1.docx"', $response->headers->get('Content-Disposition'));
    }

    public function test_nobody_outside_the_batch_can_see_or_change_anything(): void
    {
        $material = $this->uploaded('ch1.pdf', '%PDF-1.7 hello');
        $file = route('batch_materials.file', $material);

        foreach ([$this->makeStudent('Omar', 'Ali')->user, $this->makeTeacher('Sir Hamza')->user] as $user) {
            $this->materials($user)->assertForbidden();
            $this->get($file)->assertForbidden();
        }
        foreach ([$this->student->user, $this->makeTeacher('Sir Hamza')->user] as $user) {
            $this->begin($user, 'x.pdf', 10)->assertForbidden();
            $this->piece($material->id, 'x', 0)->assertForbidden();
            $this->deleteJson("/api/batch-materials/{$material->id}")->assertForbidden();
        }

        BatchEnrollment::query()->delete();
        $this->actingAs($this->student->user)->get($file)->assertForbidden();
        auth()->logout();
        $this->get($file)->assertRedirect('/login');
    }

    public function test_an_unfinished_upload_is_hidden_and_can_be_continued(): void
    {
        $pdf = '%PDF-1.7 '.str_repeat('abcdefghij', 50);
        $id = $this->begin($this->teacher->user, 'ch1.pdf', strlen($pdf))->json('id');
        $this->piece($id, substr($pdf, 0, 200), 0)->assertJson(['received' => 200, 'done' => false]);
        $this->materials($this->student->user)->assertJsonCount(0, 'materials');

        $this->begin($this->teacher->user, 'ch1.pdf', strlen($pdf), 'New title')->assertJson(['id' => $id, 'received' => 200]);
        $this->piece($id, substr($pdf, 200), 200)->assertJson(['done' => true]);
        $this->assertSame($pdf, Storage::disk('private')->get(BatchMaterial::sole()->path));
        $this->assertSame('New title', BatchMaterial::sole()->title);
    }

    public function test_wrong_and_oversized_files_are_refused(): void
    {
        foreach (['virus.exe', 'page.html', 'noextension', 'shell.php'] as $name) {
            $this->begin($this->teacher->user, $name, 100)->assertStatus(422)->assertSee('Please choose a video');
        }
        $this->begin($this->teacher->user, 'big.pdf', config('recordings.document_max_bytes') + 1)->assertStatus(422)->assertSee('100 MB');
        $this->begin($this->teacher->user, 'big.mp4', config('recordings.document_max_bytes') + 1)->assertOk();

        foreach (['fake.pdf' => 'really a .pdf', 'fake.docx' => 'really a .docx', 'fake.mp4' => 'not an MP4'] as $name => $why) {
            $id = $this->begin($this->teacher->user, $name, 100)->json('id');
            $this->piece($id, str_pad('<script>alert(1)</script>', 100), 0)->assertStatus(422)->assertSee($why);
        }
        $this->assertSame(0, BatchMaterial::where('original_filename', 'like', 'fake%')->count());
    }

    public function test_deleting_removes_the_file(): void
    {
        $one = $this->uploaded('a.pdf', '%PDF-1 a');
        $two = $this->uploaded('b.pdf', '%PDF-1 bb');

        $this->actingAs($this->teacher->user)->deleteJson("/api/batch-materials/{$one->id}")->assertOk();
        Storage::disk('private')->assertMissing($one->path);

        $this->batch->delete();
        Storage::disk('private')->assertMissing($two->path);
        $this->assertSame(0, BatchMaterial::count());
    }

    public function test_files_for_one_class_are_only_for_its_students(): void
    {
        $class = LiveClass::create(['title' => 'Forces', 'class_date' => '2027-01-10', 'start_time' => '17:00', 'end_time' => '18:00', 'status' => 'scheduled', 'price' => 300]);
        $class->batches()->attach($this->batch->id);
        $url = "/api/live-classes/{$class->id}/materials";
        $pdf = '%PDF-1.7 worksheet';
        $form = ['filename' => 'sheet.pdf', 'size' => strlen($pdf), 'title' => 'Worksheet'];

        $this->actingAs($this->makeTeacher('Sir Hamza')->user)->postJson($url, $form)->assertForbidden();
        $this->actingAs($this->student->user)->postJson($url, $form)->assertForbidden();
        $id = $this->actingAs($this->teacher->user)->postJson($url, $form)->assertOk()->json('id');
        $this->piece($id, $pdf, 0)->assertOk()->assertJson(['done' => true]);
        $this->getJson($url)->assertOk()->assertJsonPath('materials.0.title', 'Worksheet')->assertJsonPath('materials.0.uploaded_by', 'Sir Bilal');
        $this->getJson("/api/teacher/live-class-batch-data/{$this->batch->id}")->assertJsonPath('batch.live_classes.0.materials_count', 1);
        $this->actingAs($this->makeUser('admin', 'Admin'))->getJson($url)->assertOk();

        // In the batch but not in this class.
        $file = route('batch_materials.file', $id);
        $this->actingAs($this->student->user)->getJson($url)->assertForbidden();
        $this->get($file)->assertForbidden();
        $this->materials($this->student->user)->assertJsonCount(0, 'materials');

        LiveClassEnrollment::create(['live_class_id' => $class->id, 'student_id' => $this->student->id, 'status' => 'enrolled']);
        $this->getJson($url)->assertOk()->assertJsonCount(1, 'materials');
        $this->get($file)->assertOk();
        $this->getJson("/api/student/live-class-batch/{$this->batch->id}")
            ->assertJsonPath('live_classes.0.materials_count', 1)->assertJsonPath('batch.materials_count', 0);

        // Deleting the batch leaves the class's files; deleting the class removes them.
        $this->batch->delete();
        $path = BatchMaterial::sole()->path;
        $class->delete();
        Storage::disk('private')->assertMissing($path);
        $this->assertSame(0, BatchMaterial::count());
    }
}
