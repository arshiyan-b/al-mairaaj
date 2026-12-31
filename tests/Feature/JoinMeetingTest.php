<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\JitsiMeetingSession;
use App\Models\LiveClass;
use App\Models\LiveClassEnrollment;
use App\Models\MeetingDetail;
use App\Models\Student;
use App\Models\User;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class JoinMeetingTest extends TestCase
{
    use UsesTestSchema;

    private const SECRET = 'a-test-secret-that-is-long-enough-for-hs256';

    private const ZOOM = 'https://zoom.us/j/9';

    private Student $student;
    private Batch $batch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSchema();
        $this->setUpBatchSchema();
        (require database_path('migrations/2026_12_24_100000_create_batch_curriculum_subject_table.php'))->up();
        $this->setUpClassSchema();
        // The live table was built by hand; its migration only has an id.
        Schema::create('jitsi_meeting_sessions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            foreach (['uuid', 'live_class_id', 'session_id', 'jti', 'device_hash', 'status', 'expires_at', 'last_seen_at'] as $c) {
                $t->string($c)->nullable();
            }
            $t->timestamps();
        });
        config(['services.jitsi' => ['domain' => 'meet.example.test', 'app_id' => 'app', 'app_secret' => self::SECRET]]);

        // Class times are Pakistan time: this is 16:50 there.
        Carbon::setTestNow('2027-01-10 11:50:00');

        $this->batch = Batch::create(['title' => 'Physics', 'teacher_id' => $this->makeTeacher('Sir Bilal')->id, 'price' => 300]);
        $this->batch->setClasses([$this->makeSubject('CAIE', 'O Level', '5054')->id]);
        $this->makeUser('admin', 'First'); // so the student's id and login id differ
        $this->student = $this->makeStudent();
    }

    private function addClass(string $provider = 'jitsi', array $data = [], bool $enrolled = true): LiveClass
    {
        $class = LiveClass::create($data + ['title' => 'Forces', 'meeting_provider' => $provider, 'class_date' => '2027-01-10', 'start_time' => '17:00', 'end_time' => '19:00', 'status' => 'scheduled', 'price' => 300]);
        $class->batches()->attach($this->batch->id);
        $detail = MeetingDetail::create(['live_class_id' => $class->id, 'meeting_id' => 'room-1', 'link' => $provider === 'zoom' ? self::ZOOM : 'https://meet.example.test/room-1']);
        $class->update(['meeting_detail_id' => $detail->id]);
        if ($enrolled) {
            LiveClassEnrollment::create(['live_class_id' => $class->id, 'student_id' => $this->student->id, 'status' => 'enrolled']);
        }

        return $class;
    }

    private function join(LiveClass $class)
    {
        return $this->actingAs($this->student->user)->postJson('/meeting/join', ['live_class_id' => $class->id]);
    }

    private function token(string $url): object
    {
        $this->assertStringStartsWith('https://meet.example.test/room-1?jwt=', $url);
        JWT::$timestamp = now()->timestamp;

        return JWT::decode(urldecode(explode('#', explode('?jwt=', $url)[1])[0]), new Key(self::SECRET, 'HS256'));
    }

    protected function tearDown(): void
    {
        JWT::$timestamp = null;
        parent::tearDown();
    }

    public function test_a_student_joins_as_themselves_and_not_as_moderator(): void
    {
        $this->assertNotSame($this->student->id, $this->student->user_id);
        $token = $this->token($this->join($this->addClass())->assertOk()->json('meeting_url'));

        $this->assertSame('room-1', $token->room);
        $this->assertSame((string) $this->student->user_id, $token->context->user->id);
        $this->assertSame('member', $token->context->user->affiliation);
        $this->assertFalse($token->context->user->moderator);
        $this->assertEquals($this->student->user_id, JitsiMeetingSession::sole()->user_id);
    }

    public function test_the_token_outlasts_the_class_within_limits(): void
    {
        $minutes = fn (LiveClass $class) => ($this->token($this->join($class)->json('meeting_url'))->exp - now()->timestamp) / 60;

        $this->assertEquals(160, $minutes($this->addClass())); // ends 19:00, so valid to 19:30
        $this->assertEquals(60, $minutes($this->addClass(data: ['start_time' => '16:00', 'end_time' => '17:00'])));
        $this->assertEquals(360, $minutes($this->addClass(data: ['class_date' => '2027-01-20'])));
    }

    public function test_zoom_classes_open_their_own_link_for_everyone(): void
    {
        $class = $this->addClass('zoom');

        $this->join($class)->assertOk()->assertJsonPath('meeting_url', self::ZOOM);
        $this->actingAs($this->batch->teacher->user)->get("/teacher/jitsi/{$class->id}/join")->assertRedirect(self::ZOOM);
        $this->actingAs($this->makeUser('admin', 'Admin'))->get("/admin/jitsi/{$class->id}/join")->assertRedirect(self::ZOOM);
    }

    public function test_students_cannot_join_closed_classes_or_ones_they_are_not_in(): void
    {
        $this->join($this->addClass(data: ['status' => 'canceled']))->assertForbidden()->assertJsonPath('message', 'This class was canceled.');
        $this->join($this->addClass(data: ['status' => 'completed']))->assertForbidden();
        $this->join($this->addClass(enrolled: false))->assertForbidden();
        $this->assertSame(0, JitsiMeetingSession::count());
    }

    public function test_only_the_classs_own_teacher_and_admins_moderate(): void
    {
        $class = $this->addClass();
        $moderates = fn (User $user, string $area) => $this->token($this->actingAs($user)->get("/{$area}/jitsi/{$class->id}/join")
            ->assertRedirect()->headers->get('Location'))->context->user->moderator;

        $this->assertTrue($moderates($this->batch->teacher->user, 'teacher'));
        $this->assertTrue($moderates($this->makeUser('admin', 'Admin'), 'admin'));
        $this->actingAs($this->makeTeacher('Sir Other')->user)->get("/teacher/jitsi/{$class->id}/join")->assertForbidden();
    }

    public function test_only_the_teacher_is_asked_to_record_when_they_come_in(): void
    {
        $class = $this->addClass();
        $prompt = '#config.recordings.suggestRecording=true';
        $url = fn (User $user, string $area) => $this->actingAs($user)->get("/{$area}/jitsi/{$class->id}/join")->headers->get('Location');

        $teacher = $url($this->batch->teacher->user, 'teacher');
        $this->assertStringEndsWith($prompt, $teacher);
        $this->assertTrue($this->token($teacher)->context->features->recording);

        // Admins look in on classes: they can record, but are not asked to.
        $admin = $url($this->makeUser('admin', 'Admin'), 'admin');
        $this->assertStringNotContainsString($prompt, $admin);
        $this->assertTrue($this->token($admin)->context->features->recording);

        $student = $this->join($class)->json('meeting_url');
        $this->assertStringNotContainsString($prompt, $student);
        $this->assertFalse($this->token($student)->context->features->recording);
    }

    public function test_a_teacher_can_create_zoom_and_jitsi_classes(): void
    {
        $create = fn (array $data) => $this->actingAs($this->batch->teacher->user)->postJson('/api/teacher/live-class-store', $data + [
            'batch_id' => $this->batch->id, 'title' => 'Waves', 'class_date' => '2027-01-12', 'start_time' => '17:00', 'end_time' => '18:00', 'status' => 'scheduled',
        ]);

        $create(['meeting_provider' => 'zoom'])->assertJsonValidationErrors(['meeting_link' => 'Zoom classes need their meeting link.']);
        $create(['meeting_provider' => 'zoom', 'meeting_link' => self::ZOOM])->assertOk();
        $create(['meeting_provider' => 'jitsi', 'meeting_link' => ''])->assertOk();

        $links = LiveClass::orderBy('id')->get()->map(fn ($class) => $class->meetingDetail->link);
        $this->assertSame(self::ZOOM, $links[0]);
        $this->assertStringStartsWith('https://meet.example.test/class-', $links[1]);
    }

    public function test_the_dashboard_lists_only_my_classes_that_are_still_to_come(): void
    {
        Schema::create('books', function (Blueprint $t) {
            $t->id();
            $t->softDeletes();
            $t->timestamps();
        });
        $later = $this->addClass(data: ['class_date' => '2027-01-11', 'start_time' => '09:00', 'end_time' => '10:00']);
        $running = $this->addClass(data: ['start_time' => '16:00', 'end_time' => '17:00']);
        $this->addClass(data: ['class_date' => '2027-01-09']);
        $this->addClass(data: ['status' => 'canceled']);
        $this->addClass(enrolled: false);

        $this->actingAs($this->student->user)->getJson('/api/student/dashboard-data')->assertOk()
            ->assertJsonPath('upcoming_classes.*.id', [$running->id, $later->id])
            ->assertJsonPath('upcoming_classes.0.starts_at', '2027-01-10T16:00:00+05:00');
    }
}
