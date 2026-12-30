<?php

namespace Tests\Feature;

use App\Mail\AcademyMessage;
use App\Models\Teacher;
use App\Models\TeacherApplication;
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
        \Illuminate\Support\Facades\Schema::table('teacher_applications', fn ($t) => $t->string('email')->nullable());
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

    private function application(string $email, string $status = 'pending', string $name = 'Sir Usman'): TeacherApplication
    {
        \Illuminate\Support\Facades\DB::table('teacher_applications')->insert(['name' => $name, 'email' => $email, 'status' => $status]);

        return TeacherApplication::latest('id')->first();
    }

    public function test_approving_an_application_creates_the_login(): void
    {
        $application = $this->application('usman@example.test');
        $this->actingAs($this->makeUser('admin', 'Admin'))->put("/admin/teacher/application/update/status/{$application->id}", ['status' => 'approved'])->assertSessionHas('success');

        $teacher = $application->teacher()->first();
        $this->assertSame('usman@example.test', $teacher->user->email);
        $this->assertSame('teacher', $teacher->user->role->slug);
        Mail::assertSentCount(1);
        Mail::assertSent(AcademyMessage::class, fn ($mail) => $mail->hasTo('usman@example.test') && str_contains($mail->body, route('forgot.password')));

        // Approving again changes nothing about the login.
        $password = $teacher->user->password;
        $this->put("/admin/teacher/application/update/status/{$application->id}", ['status' => 'approved'])->assertSessionHas('success');
        $this->assertSame($password, $teacher->user->fresh()->password);
        Mail::assertSentCount(1);

        // The email's instructions work.
        auth()->logout();
        $this->postJson('/forgot-password', ['email' => 'usman@example.test'])->assertOk();

        $clash = $this->application($this->makeStudent()->email);
        $this->actingAs($this->makeUser('admin', 'Admin'))->put("/admin/teacher/application/update/status/{$clash->id}", ['status' => 'approved'])->assertSessionHas('error');
        $this->assertNull($clash->teacher()->first()->user_id);
    }

    public function test_the_command_gives_every_approved_teacher_a_login(): void
    {
        Teacher::query()->delete();
        $approved = Teacher::create(['name' => 'Sir A', 'application_id' => $this->application('a@example.test', 'approved')->id]);
        $rejected = Teacher::create(['name' => 'Sir B', 'application_id' => $this->application('b@example.test', 'rejected')->id]);
        $off = $this->withProfile(Teacher::create(['name' => 'Sir C']), 'c@example.test');
        $off->update(['is_active' => false]);
        $lost = $this->application('d@example.test', 'approved');
        $none = Teacher::create(['name' => 'Sir E']);

        $this->artisan('teachers:create-missing-logins')->expectsOutputToContain('Preview only')->assertSuccessful();
        $this->assertNull($approved->fresh()->user_id);
        $this->assertNull($lost->teacher()->first());

        $this->artisan('teachers:create-missing-logins', ['--force' => true])->expectsOutputToContain('There is no email on their profile.')->assertSuccessful();
        $this->assertSame('a@example.test', $approved->fresh()->user->email);
        $this->assertSame('c@example.test', $off->fresh()->user->email);
        $this->assertSame('d@example.test', $lost->teacher()->first()->user->email);
        $this->assertNull($rejected->fresh()->user_id);
        $this->assertNull($none->fresh()->user_id);
        // On the server these go out when the command ends; tests have to ask.
        app(\Illuminate\Support\Defer\DeferredCallbackCollection::class)->invoke();
        Mail::assertSentCount(2); // not the inactive one
    }
}
