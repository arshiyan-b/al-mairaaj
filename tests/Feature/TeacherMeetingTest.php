<?php

namespace Tests\Feature;

use App\Mail\TeacherMeetingNotice;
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

        return JWT::decode(urldecode(explode('?jwt=', $url)[1]), new Key(self::SECRET, 'HS256'));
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
        $this->assertFalse($token->context->features->recording);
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
}
