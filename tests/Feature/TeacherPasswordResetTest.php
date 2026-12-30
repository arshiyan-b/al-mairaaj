<?php

namespace Tests\Feature;

use App\Mail\TeacherPasswordReset;
use App\Models\Teacher;
use App\Models\TeacherProfile;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TeacherPasswordResetTest extends TestCase
{
    use UsesTestSchema;

    private const NEW = 'New&Pass<1>';

    private Teacher $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSchema();
        $this->setUpBatchSchema();
        $this->setUpClassSchema();
        Schema::create('subjects', fn (Blueprint $t) => $t->id());
        $this->teacher = $this->makeTeacher('Omar Ali');
        $this->actingAs($this->makeUser('admin', 'Admin'));
    }

    private function resetPassword(array $extra = [])
    {
        return $this->post("/admin/teacher/{$this->teacher->id}/reset-password", $extra + ['password' => self::NEW, 'password_confirmation' => self::NEW]);
    }

    private function assertPasswordIs(string $password): void
    {
        $this->assertTrue(Hash::check($password, $this->teacher->user->fresh()->password));
    }

    public function test_nothing_is_emailed_unless_the_box_is_ticked(): void
    {
        Mail::fake();
        $this->resetPassword()->assertSessionHas('success', 'Teacher password reset successfully.');
        $this->assertPasswordIs(self::NEW);
        Mail::assertNothingSent();
    }

    public function test_the_new_password_is_emailed_with_the_login_address(): void
    {
        Mail::fake();
        // As before logins followed the profile.
        TeacherProfile::withoutEvents(fn () => TeacherProfile::create(['teacher_id' => $this->teacher->id, 'name' => 'Omar Ali', 'email' => 'omar@example.test']));

        $this->resetPassword(['email_teacher' => '1'])->assertSessionHas('success', 'Password reset and emailed to omar@example.test.');

        $this->assertPasswordIs(self::NEW);
        Mail::assertSentCount(1);
        Mail::assertSent(TeacherPasswordReset::class, function ($mail) {
            $mail->assertSeeInHtml(self::NEW)->assertSeeInHtml($this->teacher->user->email);
            $mail->assertSeeInText(self::NEW);

            return $mail->hasTo('omar@example.test') && ! str_contains($mail->envelope()->subject, self::NEW);
        });
    }

    public function test_the_admin_is_told_when_the_email_fails(): void
    {
        // As before logins followed the profile.
        TeacherProfile::withoutEvents(fn () => TeacherProfile::create(['teacher_id' => $this->teacher->id, 'name' => 'Omar Ali', 'email' => 'not an address']));

        $this->resetPassword(['email_teacher' => '1'])->assertSessionHas('error')->assertSessionMissing('success');
        $this->assertPasswordIs(self::NEW);
    }

    public function test_a_rejected_password_is_not_emailed(): void
    {
        Mail::fake();
        $this->resetPassword(['email_teacher' => '1', 'password_confirmation' => 'different'])->assertSessionHasErrors('password');
        $this->assertPasswordIs('secret');
        Mail::assertNothingSent();
    }

    public function test_the_form_shows_where_the_email_goes(): void
    {
        $this->get('/admin/teachers')->assertOk()->assertSee('Email the new password to the teacher')->assertSee("Goes to {$this->teacher->user->email}");
    }
}
