<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\ClassRecording;
use App\Models\LiveClass;
use App\Models\MeetingDetail;
use App\Models\Teacher;
use App\Models\TeacherMeeting;
use App\Models\TeacherMeetingRecording;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImportJibriRecordingsTest extends TestCase
{
    use UsesTestSchema;

    private const ROOM = 'class-0b9f6c1e-1111-4222-8333-944445555666';

    private string $dir;
    private LiveClass $class;
    private Teacher $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSchema();
        $this->setUpBatchSchema();
        (require database_path('migrations/2026_12_24_100000_create_batch_curriculum_subject_table.php'))->up();
        $this->setUpClassSchema();
        (require database_path('migrations/2026_12_30_200000_create_teacher_meetings_tables.php'))->up();
        (require database_path('migrations/2026_12_30_300000_create_teacher_meeting_recordings_table.php'))->up();
        Storage::fake('private');

        $this->dir = sys_get_temp_dir().'/jibri-'.uniqid();
        File::makeDirectory($this->dir);
        config(['recordings.jibri_dir' => $this->dir]);

        $subject = $this->makeSubject('CAIE', 'O Level', '5054');
        $this->teacher = $this->makeTeacher();
        $batch = Batch::createForClasses(['title' => 'Physics', 'teacher_id' => $this->teacher->id], [$subject->id], $subject->grade_id);
        $this->class = LiveClass::create(['title' => 'Forces', 'class_date' => '2027-01-10', 'start_time' => '17:00', 'end_time' => '18:00', 'status' => 'scheduled', 'price' => 0]);
        $this->class->batches()->attach($batch->id);
        $detail = MeetingDetail::create(['live_class_id' => $this->class->id, 'meeting_id' => self::ROOM, 'link' => 'https://meet.example.test/'.self::ROOM]);
        $this->class->update(['meeting_detail_id' => $detail->id]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private static function box(string $type, string $data): string
    {
        return pack('N', strlen($data) + 8).$type.$data;
    }

    /** Lays out a recording the way Jibri does. */
    private function jibri(string $session, string $room = self::ROOM, int $age = 600, bool $complete = true, bool $metadata = true): string
    {
        File::makeDirectory("{$this->dir}/{$session}");
        if ($metadata) {
            File::put("{$this->dir}/{$session}/metadata.json", json_encode(['meeting_url' => "https://meet.example.test/{$room}", 'participants' => []]));
        }
        $file = "{$this->dir}/{$session}/{$room}_2027-01-10-17-02-11.mp4";
        File::put($file, self::box('ftyp', 'isom'.str_repeat("\0", 60)).self::box('mdat', str_repeat('v', 500)).($complete ? self::box('moov', 'index') : ''));
        touch($file, time() - $age);

        return $file;
    }

    public function test_a_finished_recording_reaches_the_class_teacher(): void
    {
        $file = $this->jibri('abc');
        $bytes = File::get($file);
        $this->artisan('recordings:import-jibri')->assertSuccessful();

        $recording = ClassRecording::sole();
        $this->assertSame([$this->class->id, 'Forces', 'ready', strlen($bytes)], [$recording->live_class_id, $recording->title, $recording->status, (int) $recording->file_size]);
        $this->assertSame($bytes, Storage::disk('private')->get($recording->path));
        $this->assertDirectoryDoesNotExist("{$this->dir}/abc");

        $url = $this->actingAs($this->teacher->user)->getJson("/api/live-classes/{$this->class->id}/recordings")->assertOk()->json('recordings.0.stream_url');
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'video/mp4');
        $this->actingAs($this->makeTeacher('Sir Hamza')->user)->get($url)->assertForbidden();
    }

    public function test_a_teacher_meetings_recording_is_for_admins_only(): void
    {
        $meeting = TeacherMeeting::create(['title' => 'Quick meeting', 'starts_at' => now()->subHours(3), 'ends_at' => now()->subHours(2), 'room' => 'meeting-abc', 'status' => 'scheduled']);
        $meeting->teachers()->sync([$this->teacher->id]);
        $bytes = File::get($this->jibri('abc', 'meeting-abc'));
        $this->jibri('def', 'meeting-abc');
        $this->artisan('recordings:import-jibri')->assertSuccessful();

        $this->assertSame(0, ClassRecording::count());
        $this->assertSame(['Quick meeting', 'Quick meeting (part 2)'], $meeting->recordings()->pluck('title')->all());
        $recording = $meeting->recordings()->first();
        $stream = "/admin/meeting-recordings/{$recording->id}/stream";

        $this->actingAs($this->makeUser('admin', 'Principal'))->get('/admin/meetings')->assertOk()->assertSee('Recordings (2)');
        $this->get("/admin/meetings/{$meeting->id}/recordings")->assertOk()->assertSee($stream, false);
        $this->assertSame($bytes, $this->get($stream)->assertOk()->assertHeader('Content-Type', 'video/mp4')->baseResponse->getFile()->getContent());

        $this->actingAs($this->teacher->user);
        $this->assertNotSame(200, $this->get($stream)->status());
        $this->assertNotSame(200, $this->get("/admin/meetings/{$meeting->id}/recordings")->status());
        $this->delete("/admin/meeting-recordings/{$recording->id}");
        $this->assertSame(2, TeacherMeetingRecording::count());

        $this->actingAs($this->makeUser('admin', 'Second'))->delete("/admin/meeting-recordings/{$recording->id}")->assertRedirect("/admin/meetings/{$meeting->id}/recordings");
        $this->assertSame(1, TeacherMeetingRecording::count());
        Storage::disk('private')->assertMissing($recording->path);
    }

    public function test_a_recording_in_progress_is_left_alone(): void
    {
        $file = $this->jibri('abc', age: 5);
        $this->artisan('recordings:import-jibri')->assertSuccessful();
        $this->assertFileExists($file);
        $this->assertSame(0, ClassRecording::count());
    }

    public function test_recording_twice_makes_two_parts_and_nothing_is_added_again(): void
    {
        $this->jibri('abc');
        $this->jibri('def', metadata: false); // falls back to the file's name
        $this->artisan('recordings:import-jibri')->assertSuccessful();
        $this->artisan('recordings:import-jibri')->assertSuccessful();
        $this->assertSame(['Forces', 'Forces (part 2)'], ClassRecording::orderBy('id')->pluck('title')->all());
    }

    public function test_unknown_rooms_and_broken_videos_stay_where_they_are(): void
    {
        $files = [$this->jibri('abc', 'some-other-room'), $this->jibri('def', complete: false)];
        $good = $this->jibri('ghi');
        $this->artisan('recordings:import-jibri')->assertFailed();

        foreach ($files as $file) {
            $this->assertFileExists($file);
        }
        $this->assertFileDoesNotExist($good);
        $this->assertSame(1, ClassRecording::count());
    }

    public function test_nothing_happens_without_a_folder(): void
    {
        config(['recordings.jibri_dir' => null]);
        $this->artisan('recordings:import-jibri')->assertSuccessful();
        config(['recordings.jibri_dir' => '/no/such/folder']);
        $this->artisan('recordings:import-jibri')->assertFailed();
    }
}
