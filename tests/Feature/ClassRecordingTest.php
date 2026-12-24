<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\ClassRecording;
use App\Models\LiveClass;
use App\Models\LiveClassEnrollment;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ClassRecordingTest extends TestCase
{
    use UsesTestSchema;

    private const MP4 = "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom";

    private LiveClass $class;
    private Teacher $teacher;
    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSchema();
        $this->setUpBatchSchema();
        (require database_path('migrations/2026_12_24_100000_create_batch_curriculum_subject_table.php'))->up();
        $this->setUpClassSchema();
        Storage::fake('private');
        config(['recordings.keep_free_bytes' => 0]);

        $subject = $this->makeSubject('CAIE', 'O Level', '5054');
        $this->teacher = $this->makeTeacher();
        $batch = Batch::createForClasses(['title' => 'Physics', 'teacher_id' => $this->teacher->id], [$subject->id], $subject->grade_id);

        // 5 to 6 pm in Pakistan, which is 12:00 to 13:00 UTC.
        $this->class = LiveClass::create([
            'title' => 'Forces', 'class_date' => '2027-01-10', 'start_time' => '17:00', 'end_time' => '18:00', 'status' => 'scheduled', 'price' => 300,
        ]);
        $this->class->batches()->attach($batch->id);
        $this->student = $this->makeStudent();
        LiveClassEnrollment::create(['live_class_id' => $this->class->id, 'student_id' => $this->student->id, 'status' => 'enrolled']);

        Carbon::setTestNow('2027-01-10 13:05:00');
    }

    private function begin(User $user, int $size, string $name = 'class.mp4')
    {
        return $this->actingAs($user)->postJson("/api/live-classes/{$this->class->id}/recordings", ['title' => 'Forces', 'filename' => $name, 'size' => $size]);
    }

    private function piece(int $id, string $bytes, int $offset)
    {
        return $this->call('POST', "/api/class-recordings/{$id}/chunk", [], [], [], [
            'CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_UPLOAD_OFFSET' => (string) $offset,
        ], $bytes);
    }

    private function uploaded(?User $by = null): ClassRecording
    {
        $video = self::MP4.str_repeat('abcdefghij', 100);
        $id = $this->begin($by ?? $this->teacher->user, strlen($video))->assertOk()->json('id');
        $this->piece($id, $video, 0)->assertOk()->assertJson(['done' => true]);

        return ClassRecording::findOrFail($id);
    }

    public function test_a_video_arrives_in_pieces_and_can_be_continued(): void
    {
        $video = self::MP4.str_repeat('abcdefghij', 100);
        $id = $this->begin($this->teacher->user, strlen($video))->assertOk()->assertJson(['received' => 0])->json('id');
        $this->piece($id, substr($video, 0, 400), 0)->assertOk()->assertJson(['received' => 400, 'done' => false]);

        // A piece whose answer got lost is sent again: nothing is duplicated.
        $this->piece($id, substr($video, 0, 400), 0)->assertOk()->assertJson(['received' => 400, 'done' => false]);
        $this->assertSame(0, ClassRecording::ready()->count());

        // Choosing the same file later continues it.
        $this->begin($this->teacher->user, strlen($video))->assertJson(['id' => $id, 'received' => 400]);
        $this->piece($id, substr($video, 400), 400)->assertOk()->assertJson(['done' => true]);

        $recording = ClassRecording::sole();
        $this->assertSame($video, Storage::disk('private')->get($recording->path));
        $this->assertStringEndsWith('.mp4', $recording->path);
    }

    public function test_an_enrolled_student_can_watch_and_skip_ahead(): void
    {
        $recording = $this->uploaded();
        $list = $this->actingAs($this->student->user)->getJson("/api/live-classes/{$this->class->id}/recordings")->assertOk();
        $this->assertSame('Forces', $list->json('recordings.0.title'));
        $this->assertArrayNotHasKey('filename', $list->json('recordings.0'));

        $url = $list->json('recordings.0.stream_url');
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'video/mp4');
        $this->get($url, ['Range' => 'bytes=100-199'])->assertStatus(206)->assertHeader('Content-Length', '100');

        $row = $this->getJson('/api/student/live-class-batch/'.$this->class->batches->first()->id)->assertOk()->json('live_classes.0');
        $this->assertSame(1, $row['recordings_count']);
        $this->assertSame(1, $this->getJson('/api/student/live-classes-data')->assertOk()->json('enrollments.0.live_class.recordings_count'));
    }

    public function test_nobody_else_can_watch(): void
    {
        $url = route('class_recordings.stream', $this->uploaded());

        $others = [$this->makeStudent('Omar', 'Ali')->user, $this->makeTeacher('Sir Hamza')->user];
        foreach ($others as $user) {
            $this->actingAs($user)->get($url)->assertForbidden();
            $this->getJson("/api/live-classes/{$this->class->id}/recordings")->assertForbidden();
        }

        LiveClassEnrollment::query()->update(['status' => 'cancelled']);
        $this->actingAs($this->student->user)->get($url)->assertForbidden();

        auth()->logout();
        $this->get($url)->assertRedirect('/login');
    }

    public function test_only_the_class_teacher_and_admins_can_upload_or_delete(): void
    {
        foreach ([$this->student->user, $this->makeTeacher('Sir Hamza')->user] as $user) {
            $this->begin($user, 100)->assertForbidden();
        }

        $recording = $this->uploaded($this->makeUser('admin', 'Admin'));
        foreach ([$this->student->user, $this->makeTeacher('Sir Hamza')->user] as $user) {
            $this->actingAs($user)->deleteJson("/api/class-recordings/{$recording->id}")->assertForbidden();
            $this->piece($recording->id, 'x', 0)->assertForbidden();
        }

        $this->actingAs($this->teacher->user)->deleteJson("/api/class-recordings/{$recording->id}")->assertOk();
        Storage::disk('private')->assertMissing($recording->path);
        $this->assertSame(0, ClassRecording::count());
    }

    public function test_uploads_open_when_the_class_ends_in_pakistan_time(): void
    {
        Carbon::setTestNow('2027-01-10 12:59:00');
        $this->begin($this->teacher->user, 100)->assertStatus(422)->assertSee('once the class has ended');

        $this->class->update(['status' => 'completed']);
        $this->begin($this->teacher->user, 100)->assertOk();

        $this->class->update(['status' => 'canceled']);
        Carbon::setTestNow('2027-01-11 12:00:00');
        $this->begin($this->teacher->user, 100, 'other.mp4')->assertStatus(422)->assertSee('canceled');
    }

    public function test_files_that_are_not_videos_are_refused_on_the_first_piece(): void
    {
        foreach (['<?php echo 1; ?>'.str_repeat(' ', 80), "\x1A\x45\xDF\xA3 matroska".str_repeat(' ', 80), "\x00\x00\x00\x18ftypM4A ".str_repeat(' ', 80)] as $contents) {
            $id = $this->begin($this->teacher->user, 5000, 'fake.mp4')->json('id');
            $this->piece($id, $contents, 0)->assertStatus(422)->assertSee('not an MP4');
        }
        $this->assertSame(0, ClassRecording::count());
        $this->assertSame([], Storage::disk('private')->allFiles());

        $this->begin($this->teacher->user, config('recordings.max_bytes') + 1)->assertStatus(422);
    }

    public function test_more_data_than_announced_is_refused(): void
    {
        $id = $this->begin($this->teacher->user, 60)->json('id');
        $this->piece($id, self::MP4.str_repeat('x', 200), 0)->assertStatus(422);
        $this->assertSame(0, ClassRecording::ready()->count());
    }

    public function test_abandoned_uploads_are_cleared(): void
    {
        $id = $this->begin($this->teacher->user, 5000)->json('id');
        $this->piece($id, self::MP4, 0)->assertOk();

        Carbon::setTestNow(now()->addDays(3));
        $this->begin($this->teacher->user, 6000, 'new.mp4')->assertOk();
        $this->assertNull(ClassRecording::find($id));
        $this->assertSame([], Storage::disk('private')->allFiles());
    }

    public function test_class_pages_show_the_recording(): void
    {
        $this->uploaded();
        $this->withoutVite()->actingAs($this->makeUser('admin', 'Admin'))
            ->get("/admin/live_class/{$this->class->id}")->assertOk()->assertSee('Class Recording');
        $this->get('/admin/live_class_batches/caie/o-level/'.$this->class->batches->first()->id)->assertOk()->assertSee('Recording uploaded');

        $row = $this->actingAs($this->teacher->user)
            ->getJson('/api/teacher/live-class-batch-data/'.$this->class->batches->first()->id)->assertOk()->json('batch.live_classes.0');
        $this->assertSame([1, true], [$row['recordings_count'], $row['has_ended']]);
        $this->actingAs($this->student->user)->get("/live-class/{$this->class->id}/recording")->assertOk();
    }
}
