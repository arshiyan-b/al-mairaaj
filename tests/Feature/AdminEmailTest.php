<?php

namespace Tests\Feature;

use App\Mail\AcademyMessage;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\TeacherProfile;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AdminEmailTest extends TestCase
{
    use UsesTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSchema();
        $this->setUpBatchSchema();
        $this->setUpClassSchema();
        $this->actingAs($this->makeUser('admin', 'Admin'));
    }

    private function send(string $audience, array $ids, array $extra = [])
    {
        return $this->postJson("/admin/emails/{$audience}", $extra + ['subject' => 'Eid holidays', 'message' => "No classes on Friday.\nSee you Monday.", 'ids' => $ids]);
    }

    public function test_only_the_ticked_students_get_their_own_email(): void
    {
        Mail::fake();
        [$a, $b, $c] = [$this->makeStudent('Ayesha'), $this->makeStudent('Bilal'), $this->makeStudent('Careem')];

        $this->send('students', [$a->id, $b->id])->assertOk()->assertExactJson(['sent' => [$a->id, $b->id], 'failed' => []]);

        Mail::assertSentCount(2);
        Mail::assertSent(AcademyMessage::class, fn ($mail) => $mail->hasTo($a->email) && ! $mail->hasTo($b->email) && $mail->name === 'Ayesha');
        Mail::assertNotSent(AcademyMessage::class, fn ($mail) => $mail->hasTo($c->email));
    }

    public function test_teachers_are_emailed_at_their_profile_address_or_else_their_login(): void
    {
        Mail::fake();
        $withProfile = $this->makeTeacher('Sana Tariq');
        // As before logins followed the profile.
        TeacherProfile::withoutEvents(fn () => TeacherProfile::create(['teacher_id' => $withProfile->id, 'name' => 'Sana Tariq', 'email' => 'sana@example.test']));
        $loginOnly = $this->makeTeacher('Omar Ali');
        $noEmail = Teacher::create(['name' => 'No Email']);

        $this->send('teachers', [$withProfile->id, $loginOnly->id, $noEmail->id])->assertOk()->assertJsonPath('failed', [$noEmail->id]);

        Mail::assertSentCount(2);
        Mail::assertSent(AcademyMessage::class, fn ($mail) => $mail->hasTo('sana@example.test') && $mail->role === 'teacher');
        Mail::assertSent(AcademyMessage::class, fn ($mail) => $mail->hasTo($loginOnly->user->email));
    }

    public function test_one_bad_address_does_not_stop_the_others(): void
    {
        $bad = $this->makeStudent('Bad');
        $bad->update(['email' => 'not an address']);
        $good = $this->makeStudent('Good');

        $this->send('students', [$bad->id, $good->id])->assertOk()->assertExactJson(['sent' => [$good->id], 'failed' => [$bad->id]]);
    }

    public function test_the_message_is_escaped_and_keeps_its_lines(): void
    {
        $mail = new AcademyMessage('Fees & dates', "Line one\n<script>x</script>", 'Ayesha', 'student');
        $mail->assertHasSubject('Fees & dates');
        $mail->assertSeeInHtml('Line one<br />', false);
        $mail->assertDontSeeInHtml('<script>', false);
        $mail->assertSeeInText("Line one\n<script>x</script>");
    }

    public function test_the_pages_list_people_and_are_in_the_menu(): void
    {
        $student = $this->makeStudent();
        $this->makeTeacher('Omar Ali');

        $this->get('/admin/emails/students')->assertOk()->assertSee($student->email)->assertSee('Email teachers')->assertDontSee('Omar Ali');
        $this->get('/admin/emails/teachers')->assertOk()->assertSee('Omar Ali');
        $this->get('/admin/emails/parents')->assertNotFound();
    }

    public function test_incomplete_or_oversized_requests_are_refused(): void
    {
        Mail::fake();
        $this->send('students', [])->assertUnprocessable();
        $this->send('students', [1, 2, 3, 4])->assertUnprocessable();
        $this->send('students', [Student::first()->id], ['message' => ''])->assertUnprocessable();
        Mail::assertNothingSent();
    }

    public function test_only_admins_can_send(): void
    {
        Mail::fake();
        $student = $this->makeStudent();
        foreach ([$student->user, $this->makeTeacher()->user] as $user) {
            $this->actingAs($user)->get('/admin/emails/students')->assertForbidden();
            $this->send('students', [$student->id])->assertForbidden();
        }
        Mail::assertNothingSent();
    }
}
