<?php

namespace Tests\Feature;

use App\Mail\AcademyMessage;
use App\Models\Teacher;
use App\Models\TeacherProfile;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class TeacherLoginEmailTest extends TestCase
{
    use UsesTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSchema();
        $this->setUpBatchSchema();
        $this->setUpClassSchema();
        \Illuminate\Support\Facades\Schema::create('subjects', fn ($t) => $t->id());
        Mail::fake();
    }

    private function withProfile(Teacher $teacher, string $email): Teacher
    {
        TeacherProfile::withoutEvents(fn () => TeacherProfile::create(['teacher_id' => $teacher->id, 'name' => $teacher->name, 'email' => $email]));

        return $teacher->fresh();
    }

    private function form(array $data): array
    {
        return $data + ['name' => 'Omar Ali', 'cnic' => '4210112345671', 'gender' => 'male', 'city' => 'Karachi', 'phone_number' => '0300', 'whatsapp_number' => '0300', 'address' => 'A', 'highest_degree' => 'BS', 'field_of_study' => 'Physics', 'university' => 'KU', 'experience' => '3'];
    }

    public function test_changing_the_profile_email_changes_the_login(): void
    {
        $teacher = $this->makeTeacher('Omar Ali');
        $old = $teacher->user->email;
        $this->withProfile($teacher, $old);

        $this->actingAs($teacher->user)->postJson('/api/teacher/profile-update', $this->form(['email' => $old]))->assertOk();
        Mail::assertNothingSent();

        $this->postJson('/api/teacher/profile-update', $this->form(['email' => 'omar@example.test']))->assertOk();
        $this->assertSame('omar@example.test', $teacher->user->fresh()->email);
        foreach ([$old, 'omar@example.test'] as $address) {
            Mail::assertSent(AcademyMessage::class, fn ($mail) => $mail->hasTo($address));
        }

        $this->actingAs($this->makeUser('admin', 'Admin'))->put("/admin/teacher/{$teacher->id}/update", $this->form(['email' => 'omar.ali@example.test']))->assertSessionHasNoErrors();
        $this->assertSame('omar.ali@example.test', $teacher->user->fresh()->email);
    }

    public function test_an_email_of_another_account_is_refused(): void
    {
        $teacher = $this->makeTeacher('Omar Ali');
        $this->withProfile($teacher, $teacher->user->email);
        $student = $this->makeStudent();
        $admin = $this->makeUser('admin', 'Admin');

        foreach ([$student->email, $admin->email, 'early@example.test'] as $taken) { // the last is a student with no login
            $this->actingAs($teacher->user)->postJson('/api/teacher/profile-update', $this->form(['email' => $taken]))
                ->assertStatus(422)->assertJsonPath('errors.email.0', 'Another account already uses that email.');
        }
        $this->assertSame($teacher->user->email, $teacher->user->fresh()->email);
    }

    public function test_a_new_login_uses_the_profile_email(): void
    {
        $this->actingAs($this->makeUser('admin', 'Admin'));
        $teacher = $this->withProfile(Teacher::create(['name' => 'Miss Sana']), 'sana@example.test');
        $this->post("/admin/teacher/{$teacher->id}/create-user", ['email' => 'other@example.test', 'password' => 'Secret@123'])->assertSessionHas('success');
        $this->assertSame('sana@example.test', $teacher->fresh()->user->email);

        $taken = $this->withProfile(Teacher::create(['name' => 'Miss Hira']), $this->makeStudent()->email);
        $this->post("/admin/teacher/{$taken->id}/create-user", ['password' => 'Secret@123'])->assertSessionHas('error', 'Another account already uses that email.');
        $this->assertNull($taken->fresh()->user_id);
    }

    public function test_nobody_can_register_as_a_student_with_a_teachers_email(): void
    {
        $email = $this->makeTeacher()->user->email;
        $this->postJson('/register-auth', ['first_name' => 'A', 'last_name' => 'B', 'father_name' => 'C', 'email' => $email, 'phone' => '+923001234567', 'whatsapp' => '+923001234567', 'password' => 'Secret@123', 'password_confirmation' => 'Secret@123'])
            ->assertStatus(422)->assertJsonValidationErrors('email');
        // It would have stopped the teacher from logging in.
        $this->postJson('/login-auth', ['email' => $email, 'password' => 'secret'])->assertOk()->assertJsonPath('redirect', route('teacher.dashboard'));
    }

    public function test_the_command_fixes_existing_logins_and_reports_the_rest(): void
    {
        $omar = $this->withProfile($this->makeTeacher('Omar Ali'), 'omar@example.test');
        $student = $this->makeStudent();
        $clash = $this->withProfile($this->makeTeacher('Miss Hira'), $student->email);
        $clashLogin = $clash->user->email;
        $old = $omar->user->email;

        $this->artisan('teachers:sync-login-emails')->expectsOutputToContain('Preview only')->assertSuccessful();
        $this->assertSame($old, $omar->user->fresh()->email);

        $this->artisan('teachers:sync-login-emails', ['--force' => true])->expectsOutputToContain('another account uses the profile email')->assertSuccessful();
        $this->assertSame('omar@example.test', $omar->user->fresh()->email);
        $this->assertSame($clashLogin, $clash->user->fresh()->email);
        $this->postJson('/login-auth', ['email' => 'omar@example.test', 'password' => 'secret'])->assertOk();
    }
}
