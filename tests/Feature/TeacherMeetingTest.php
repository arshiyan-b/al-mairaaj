<?php

namespace Tests\Feature;

use App\Mail\TeacherMeetingNotice;
use App\Models\Batch;
use App\Models\LiveClass;
use App\Models\Teacher;
use App\Models\TeacherMeeting;
use App\Models\User;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class TeacherMeetingTest extends TestCase
{
    use UsesTestSchema;

    private const SECRET = 'a-test-secret-that-is-long-enough-for-hs256';

    private User $admin;
    private Teacher $bilal;
    private Teacher $sana;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSchema();
        $this->setUpBatchSchema();
        $this->setUpClassSchema();
        (require database_path('migrations/2026_12_30_200000_create_teacher_meetings_tables.php'))->up();
        (require database_path('migrations/2026_12_30_300000_create_teacher_meeting_recordings_table.php'))->up();
        config(['services.jitsi' => ['domain' => 'meet.example.test', 'app_id' => 'app', 'app_secret' => self::SECRET]]);
        Mail::fake();

        Carbon::setTestNow('2027-01-10 11:00:00'); // 16:00 in Pakistan
        $this->admin = $this->makeUser('admin', 'Principal');
        $this->bilal = $this->makeTeacher('Sir Bilal');
        $this->sana = $this->makeTeacher('Miss Sana');
    }

    protected function tearDown(): void
    {
        JWT::$timestamp = null;
        parent::tearDown();
    }

    private function form(array $data = []): array
    {
        return $data + ['title' => 'Term planning', 'description' => 'Bring your schedule.', 'date' => '2027-01-10', 'start_time' => '17:00', 'end_time' => '18:00', 'teacher_ids' => [$this->bilal->id]];
    }

    private function schedule(array $data = []): TeacherMeeting
    {
        $this->actingAs($this->admin)->post('/admin/meetings', $this->form($data))->assertSessionHasNoErrors()->assertRedirect('/admin/meetings');

        return TeacherMeeting::latest('id')->first();
    }

    private function token(string $url, TeacherMeeting $meeting): object
    {
        $this->assertStringStartsWith("https://meet.example.test/{$meeting->room}?jwt=", $url);
        JWT::$timestamp = now()->timestamp;

        return JWT::decode(urldecode(explode('#', explode('?jwt=', $url)[1])[0]), new Key(self::SECRET, 'HS256'));
    }

    private function assertMailed(Teacher $teacher, string $news, int $times = 1): void
    {
        Mail::assertSent(TeacherMeetingNotice::class, fn ($mail) => $mail->hasTo($teacher->user->email) && $mail->news === $news);
        $this->assertCount($times, Mail::sent(TeacherMeetingNotice::class, fn ($mail) => $mail->hasTo($teacher->user->email) && $mail->news === $news));
    }

    public function test_an_admin_schedules_a_meeting_and_the_invited_teachers_are_emailed(): void
    {
        $this->actingAs($this->admin)->get('/admin/meetings/create')->assertOk()->assertSee('Sir Bilal');
        $meeting = $this->schedule();

        $this->assertSame('2027-01-10 12:00:00', $meeting->starts_at->toDateTimeString());
        $this->assertMailed($this->bilal, 'invited');
        Mail::assertSentCount(1);
        $mail = Mail::sent(TeacherMeetingNotice::class)->first();
        $mail->assertHasSubject('Meeting invitation: Term planning');
        $mail->assertSeeInHtml('Sun 10 Jan 2027, 5:00 PM to 6:00 PM');
        $mail->assertSeeInText('Bring your schedule.');
        // The room link would let anyone who gets the email see the room name.
        $mail->assertDontSeeInHtml($meeting->room);

        $this->get('/admin/meetings')->assertOk()->assertSee('Term planning')->assertSee('1 invited, 0 joined');
        $this->actingAs($this->bilal->user)->get('/teacher/meetings')->assertOk();
    }

    public function test_only_invited_teachers_see_and_join_it_and_only_near_its_time(): void
    {
        $meeting = $this->schedule();
        $join = "/teacher/meetings/{$meeting->id}/join";

        $this->actingAs($this->sana->user)->getJson('/api/teacher/meetings')->assertOk()->assertJsonCount(0, 'upcoming');
        $this->get($join)->assertForbidden();
        $student = $this->makeStudent();
        $this->actingAs($student->user)->getJson('/api/teacher/meetings')->assertForbidden();
        $this->assertStringNotContainsString('jwt', (string) $this->get($join)->headers->get('Location'));

        $this->actingAs($this->bilal->user)->getJson('/api/teacher/meetings')->assertJsonPath('upcoming.0.title', 'Term planning')
            ->assertJsonMissing(['room' => $meeting->room]);
        $this->get($join)->assertForbidden(); // 60 minutes early

        Carbon::setTestNow('2027-01-10 11:30:00');
        $token = $this->token($this->get($join)->assertRedirect()->headers->get('Location'), $meeting);
        $this->assertSame('Sir Bilal', $token->context->user->name);
        $this->assertSame('member', $token->context->user->affiliation);
        $this->assertFalse($token->context->features->recording);
        $this->assertSame($meeting->closesAt()->timestamp, $token->exp);

        // Joining again keeps the first time.
        Carbon::setTestNow('2027-01-10 12:30:00');
        $this->get($join)->assertRedirect();
        $this->assertSame('2027-01-10 11:30:00', (string) $meeting->teachers()->first()->pivot->joined_at);
        $this->actingAs($this->admin)->get('/admin/meetings')->assertSee('1 invited, 1 joined')->assertSee('joined 4:30 PM');

        Carbon::setTestNow('2027-01-10 13:31:00');
        $this->actingAs($this->bilal->user)->get($join)->assertForbidden();
        $this->getJson('/api/teacher/meetings')->assertJsonCount(0, 'upcoming')->assertJsonCount(1, 'past');
        $this->actingAs($this->admin)->get("/admin/meetings/{$meeting->id}/join")->assertSessionHas('error');
    }

    public function test_the_admin_hosts_it_and_can_go_in_early(): void
    {
        $meeting = $this->schedule();
        $token = $this->token($this->get("/admin/meetings/{$meeting->id}/join")->assertRedirect()->headers->get('Location'), $meeting);
        $this->assertSame('owner', $token->context->user->affiliation);
        $this->assertTrue($token->context->user->moderator);
        $this->assertTrue($token->context->features->recording);
    }

    public function test_changes_email_only_the_teachers_they_matter_to(): void
    {
        $omar = $this->makeTeacher('Sir Omar');
        $meeting = $this->schedule(['teacher_ids' => [$this->bilal->id, $omar->id]]);
        $this->get("/admin/meetings/{$meeting->id}/edit")->assertOk()->assertSee('value="17:00"', false);

        // Only the notes changed: no email.
        $this->put("/admin/meetings/{$meeting->id}", $this->form(['description' => 'New notes', 'teacher_ids' => [$this->bilal->id, $omar->id]]))->assertSessionHas('success');
        Mail::assertSentCount(2);

        $this->put("/admin/meetings/{$meeting->id}", $this->form(['start_time' => '17:30', 'teacher_ids' => [$this->bilal->id, $this->sana->id]]))->assertSessionHas('success');
        $this->assertMailed($this->bilal, 'changed');
        $this->assertMailed($this->sana, 'invited');
        $this->assertMailed($omar, 'canceled');
        Mail::assertSentCount(5);
        $this->actingAs($omar->user)->getJson('/api/teacher/meetings')->assertJsonCount(0, 'upcoming');
    }

    public function test_a_canceled_meeting_cannot_be_joined_or_edited(): void
    {
        $meeting = $this->schedule();
        $this->patch("/admin/meetings/{$meeting->id}/cancel")->assertSessionHas('success');
        $this->patch("/admin/meetings/{$meeting->id}/cancel")->assertSessionHas('error');
        $this->assertMailed($this->bilal, 'canceled');
        $this->put("/admin/meetings/{$meeting->id}", $this->form())->assertSessionHas('error');

        Carbon::setTestNow('2027-01-10 12:00:00');
        $this->actingAs($this->bilal->user)->get("/teacher/meetings/{$meeting->id}/join")->assertForbidden();
        $this->getJson('/api/teacher/meetings')->assertJsonPath('upcoming.0.status', 'canceled');
    }

    public function test_mistakes_in_the_form_are_refused(): void
    {
        $this->actingAs($this->admin);
        $off = $this->makeTeacher('Sir Off');
        $off->update(['is_active' => false]);
        $noLogin = Teacher::create(['name' => 'No Login']);

        $this->post('/admin/meetings', $this->form(['date' => '2027-01-09']))->assertSessionHasErrors('date');
        $this->post('/admin/meetings', $this->form(['end_time' => '16:00']))->assertSessionHasErrors('end_time');
        $this->post('/admin/meetings', $this->form(['teacher_ids' => []]))->assertSessionHasErrors('teacher_ids');
        $this->post('/admin/meetings', $this->form(['teacher_ids' => [$off->id]]))->assertSessionHasErrors('teacher_ids');
        $this->post('/admin/meetings', $this->form(['teacher_ids' => [$noLogin->id]]))->assertSessionHasErrors('teacher_ids');
        $this->actingAs($this->bilal->user)->post('/admin/meetings', $this->form());
        $this->assertSame(0, TeacherMeeting::count());
        Mail::assertNothingSent();
    }

    public function test_the_teachers_week_shows_classes_and_meetings_in_order(): void
    {
        (require database_path('migrations/2026_12_24_100000_create_batch_curriculum_subject_table.php'))->up();
        $subject = $this->makeSubject('CAIE', 'O Level', '5054');
        $batch = Batch::createForClasses(['title' => 'Physics', 'teacher_id' => $this->bilal->id, 'start_date' => '2026-12-01', 'end_date' => '2027-03-01', 'total_classes' => 9], [$subject->id], $subject->grade_id);
        $twin = Batch::createForClasses(['title' => 'Physics 2', 'teacher_id' => $this->bilal->id], [$subject->id], $subject->grade_id);
        $other = Batch::createForClasses(['title' => 'Other', 'teacher_id' => $this->sana->id], [$subject->id], $subject->grade_id);
        $add = function (string $title, string $date, string $start, string $end, Batch ...$batches) {
            $class = LiveClass::create(['title' => $title, 'class_date' => $date, 'start_time' => $start, 'end_time' => $end, 'status' => 'scheduled']);
            $class->batches()->attach(collect($batches)->pluck('id'));

            return $class;
        };
        // Now is Sunday 10 January, 16:00 in Pakistan.
        $add('Last week', '2027-01-03', '10:00', '11:00', $batch);
        $add('Monday', '2027-01-04', '10:00', '11:00', $batch);
        $add('Late tonight', '2027-01-10', '22:00', '23:30', $batch, $twin);
        $add('Next week', '2027-01-11', '00:30', '01:30', $batch);
        $add('Not mine', '2027-01-10', '18:00', '19:00', $other);
        $this->schedule();

        $data = $this->actingAs($this->bilal->user)->getJson('/api/teacher/overview')->assertOk()->json();
        $this->assertSame('2027-01-04', $data['week']['start']);
        $this->assertSame(['Monday', 'Term planning', 'Late tonight'], array_column($data['week']['items'], 'title'));
        $this->assertSame('Term planning', $data['next']['title']);
        $this->assertSame(['Monday', 'Last week'], array_column($data['missing_recordings'], 'title'));

        $this->assertSame(['Next week'], array_column($this->getJson('/api/teacher/overview?week=2027-01-13')->json('week.items'), 'title'));
        $this->getJson('/api/teacher/overview?week=nonsense')->assertOk()->assertJsonPath('week.start', '2027-01-04');

        $list = collect($this->getJson('/api/teacher/batches')->assertOk()->json('batches'));
        $this->assertEqualsCanonicalizing(['Physics', 'Physics 2'], $list->pluck('title')->all());
        $this->assertSame(4, $list->firstWhere('title', 'Physics')['classes_count']);
        $this->assertArrayNotHasKey('status', $list->first());
        $this->get('/teacher/batches')->assertOk();
        $this->getJson("/api/teacher/live-class-batch-data/{$batch->id}")->assertOk()->assertJsonPath('batch.live_classes.0.title', 'Last week')->assertJsonMissingPath('batch.status');
        $this->getJson("/api/teacher/live-class-batch-data/{$other->id}")->assertForbidden();
        $this->actingAs($this->makeStudent()->user)->getJson('/api/teacher/overview')->assertForbidden();
    }

    public function test_an_admin_starts_a_meeting_now_and_goes_straight_in(): void
    {
        Carbon::setTestNow('2027-01-10 18:45:20'); // 23:45 in Pakistan, so it runs past midnight
        $form = ['title' => 'Quick meeting', 'minutes' => 30, 'teacher_ids' => [$this->bilal->id]];
        $this->actingAs($this->admin)->get('/admin/meetings/start')->assertOk()->assertSee('Start meeting')->assertDontSee('name="date"', false);
        $url = $this->post('/admin/meetings/start', $form)->assertSessionHasNoErrors()->assertRedirect()->headers->get('Location');

        $meeting = TeacherMeeting::sole();
        $this->assertTrue($this->token($url, $meeting)->context->user->moderator);
        $this->assertSame('2027-01-10 18:45:00', (string) $meeting->starts_at);
        $this->assertSame('2027-01-10 19:15:00', (string) $meeting->ends_at);
        $this->assertMailed($this->bilal, 'started');
        Mail::assertSentCount(1);
        $mail = Mail::sent(TeacherMeetingNotice::class)->first();
        $mail->assertHasSubject('Meeting on now: Quick meeting');
        $mail->assertSeeInHtml('You can join now.');
        $mail->assertSeeInText('You can join now.');

        $this->actingAs($this->bilal->user)->getJson('/api/teacher/meetings')->assertJsonPath('upcoming.0.title', 'Quick meeting');
        $this->token($this->get("/teacher/meetings/{$meeting->id}/join")->assertRedirect()->headers->get('Location'), $meeting);
        $this->actingAs($this->sana->user)->get("/teacher/meetings/{$meeting->id}/join")->assertForbidden();
    }

    public function test_starting_a_meeting_now_needs_teachers_and_an_admin(): void
    {
        $start = fn (array $data) => $this->post('/admin/meetings/start', $data + ['title' => 'Quick', 'minutes' => 30, 'teacher_ids' => [$this->bilal->id]]);
        $this->actingAs($this->admin);
        $start(['teacher_ids' => []])->assertSessionHasErrors('teacher_ids');
        $start(['teacher_ids' => [9999]])->assertSessionHasErrors('teacher_ids');
        $start(['minutes' => 9000])->assertSessionHasErrors('minutes');
        $this->actingAs($this->bilal->user);
        $start([]);
        $this->assertSame(0, TeacherMeeting::count());
        Mail::assertNothingSent();
    }
}
