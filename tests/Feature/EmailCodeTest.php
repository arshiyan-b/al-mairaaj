<?php

namespace Tests\Feature;

use App\Mail\EmailCode;
use App\Mail\ReferralFriendJoined;
use App\Models\ReferralReward;
use App\Models\ReferralSetting;
use App\Models\Student;
use App\Models\StudentUserOtp;
use App\Models\TeacherProfile;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EmailCodeTest extends TestCase
{
    use UsesTestSchema;

    private const NEW = 'Newer@123';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSchema();
        Schema::create('student_wallets', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('student_id');
            $t->decimal('balance', 12, 2)->default(0);
            $t->string('currency')->nullable();
            $t->string('status')->nullable();
            $t->timestamps();
        });
        Schema::create('sessions', function (Blueprint $t) {
            $t->string('id');
            $t->unsignedBigInteger('user_id')->nullable();
        });
        Mail::fake();
    }

    private function register(): void
    {
        $this->postJson('/register-auth', [
            'first_name' => 'New', 'last_name' => 'Student', 'father_name' => 'Father', 'email' => 'new@example.test',
            'phone' => '+923001234567', 'whatsapp' => '+923001234567', 'password' => 'Secret@123', 'password_confirmation' => 'Secret@123',
        ])->assertOk();
    }

    private function code(): string
    {
        return (string) StudentUserOtp::latest('id')->first()->otp;
    }

    private function wrong(): string
    {
        return $this->code() === '111111' ? '222222' : '111111';
    }

    public function test_registering_and_confirming_with_the_code(): void
    {
        $this->register();
        Mail::assertSent(EmailCode::class, function ($mail) {
            $mail->assertHasSubject($this->code().' is your code to confirm your email');
            $mail->assertSeeInHtml('Confirm your email')->assertSeeInText($this->code());

            return $mail->hasTo('new@example.test');
        });
        $this->postJson('/verify-otp-auth', ['email' => 'new@example.test', 'otp' => $this->wrong()])->assertStatus(422);
        $this->postJson('/verify-otp-auth', ['email' => 'new@example.test', 'otp' => $this->code()])->assertOk()->assertJson(['status' => 'success']);
        $this->assertTrue(Hash::check('Secret@123', User::where('email', 'new@example.test')->value('password')));
    }

    public function test_the_link_works_and_an_old_one_explains_itself(): void
    {
        $this->register();
        $link = Mail::sent(EmailCode::class)->first()->link;
        $this->get($link.'x')->assertForbidden();

        $this->travel(11)->minutes();
        $this->get($link)->assertRedirect(route('otp', ['email' => 'new@example.test']))->assertSessionHas('error');
        $this->travelBack();
        $this->get($link)->assertRedirect(route('login'))->assertSessionHas('success');
        $this->assertNotNull(User::where('email', 'new@example.test')->first());
    }

    public function test_sending_again_waits_a_minute_repeats_the_code_and_has_a_limit(): void
    {
        $this->register();
        $first = $this->code();
        $again = fn () => $this->postJson('/resend-code', ['email' => 'new@example.test', 'type' => 'registration']);

        $this->assertLessThanOrEqual(60, $again()->assertOk()->json('wait'));
        Mail::assertSentCount(1);
        $this->travel(61)->seconds();
        $again()->assertOk();
        Mail::assertSentCount(2);
        $this->assertSame($first, $this->code());

        foreach (range(1, 4) as $i) {
            $this->travel(61)->seconds();
            $again()->assertOk();
        }
        $this->travel(61)->seconds();
        $again()->assertStatus(429);
        Mail::assertSentCount(6);
    }

    public function test_an_expired_or_guessed_code_is_replaced(): void
    {
        $this->register();
        $first = $this->code();
        $this->travel(11)->minutes();
        $this->postJson('/verify-otp-auth', ['email' => 'new@example.test', 'otp' => $first])->assertStatus(422)->assertJson(['message' => 'That code has expired. We have emailed you a new one.']);
        Mail::assertSentCount(2);

        $second = $this->code();
        foreach (range(1, 6) as $i) {
            $this->postJson('/verify-otp-auth', ['email' => 'new@example.test', 'otp' => $this->wrong()])->assertStatus(422);
        }
        // Even the right code no longer works after too many wrong ones.
        $this->postJson('/verify-otp-auth', ['email' => 'new@example.test', 'otp' => $second])->assertStatus(422);
        $this->assertNull(User::where('email', 'new@example.test')->first());
    }

    public function test_a_password_cannot_be_changed_without_the_code(): void
    {
        $student = $this->makeStudent();
        $before = $student->user->password;
        $data = ['email' => $student->email, 'password' => self::NEW, 'password_confirmation' => self::NEW];

        $this->postJson('/update-reset-password', $data)->assertForbidden();
        $this->postJson('/forgot-password', ['email' => $student->email])->assertOk();
        $this->postJson('/update-reset-password', $data + ['otp' => $this->wrong()])->assertForbidden();
        $this->assertSame($before, $student->user->fresh()->password);
    }

    public function test_the_code_changes_only_its_own_password_once(): void
    {
        $student = $this->makeStudent();
        $other = $this->makeStudent('Omar', 'Ali');
        $otherBefore = $other->user->password;

        $this->postJson('/forgot-password', ['email' => $student->email])->assertOk();
        Mail::assertSent(EmailCode::class, fn ($mail) => $mail->forReset);
        $this->postJson('/verify-reset-password-otp', ['email' => $student->email, 'otp' => $this->code()])->assertOk();

        // Naming someone else's address changes nothing for them.
        $data = ['email' => $other->email, 'password' => self::NEW, 'password_confirmation' => self::NEW];
        $this->postJson('/update-reset-password', $data)->assertOk();
        $this->assertSame($otherBefore, $other->user->fresh()->password);
        $this->assertTrue(Hash::check(self::NEW, $student->user->fresh()->password));
        $this->postJson('/update-reset-password', $data)->assertForbidden();
    }

    public function test_someone_who_never_confirmed_can_finish_by_resetting(): void
    {
        $this->register();
        // A stranger can't replace the password chosen at registration.
        $this->postJson('/login-auth', ['email' => 'new@example.test', 'password' => 'Stranger@1'])->assertUnauthorized();
        $this->postJson('/login-auth', ['email' => 'new@example.test', 'password' => 'Secret@123'])->assertOk();

        $this->postJson('/forgot-password', ['email' => 'new@example.test'])->assertOk();
        $this->postJson('/verify-reset-password-otp', ['email' => 'new@example.test', 'otp' => $this->code()])->assertOk();
        $this->postJson('/update-reset-password', ['password' => self::NEW, 'password_confirmation' => self::NEW])->assertOk();
        $this->assertTrue(Hash::check(self::NEW, User::where('email', 'new@example.test')->value('password')));
        $this->assertEquals(1, Student::where('email', 'new@example.test')->value('otp_verified'));
    }

    private function joinThrough(Student $referrer): void
    {
        $this->register();
        Student::where('email', 'new@example.test')->first()->update(['referred_by_id' => $referrer->id]);
        $data = ['email' => 'new@example.test', 'otp' => $this->code()];
        Mail::assertNotSent(ReferralFriendJoined::class);
        $this->postJson('/verify-otp-auth', $data)->assertOk();
        $this->postJson('/verify-otp-auth', $data)->assertOk();
    }

    public function test_the_referrer_hears_once_when_a_friend_confirms_their_email(): void
    {
        $referrer = $this->makeStudent('Sara', 'Malik');
        $this->joinThrough($referrer);

        Mail::assertSent(ReferralFriendJoined::class, 1);
        Mail::assertSent(ReferralFriendJoined::class, function ($mail) use ($referrer) {
            $mail->assertHasSubject('New S. joined with your referral code');
            $mail->assertSeeInHtml('Rs. 1,000')->assertSeeInHtml('pays for their first whole batch')->assertSeeInText('first whole batch');

            return $mail->hasTo($referrer->email);
        });
    }

    public function test_no_promise_is_sent_once_the_limit_is_reached(): void
    {
        $referrer = $this->makeStudent('Sara', 'Malik');
        ReferralSetting::current()->update(['max_rewards' => 1]);
        ReferralReward::create(['referrer_id' => $referrer->id, 'friend_id' => $this->makeStudent()->id, 'amount' => 1000]);
        $this->joinThrough($referrer);
        Mail::assertNotSent(ReferralFriendJoined::class);
    }

    private function teacherCode(): string
    {
        return Mail::sent(EmailCode::class)->last()->code;
    }

    public function test_a_teacher_resets_their_password_with_an_emailed_code(): void
    {
        $teacher = $this->makeTeacher('Sir Bilal');
        $email = $teacher->user->email;
        \Illuminate\Support\Facades\DB::table('sessions')->insert(['id' => 'old', 'user_id' => $teacher->user_id]);
        $new = ['password' => self::NEW, 'password_confirmation' => self::NEW];

        $this->postJson('/forgot-password', ['email' => $email])->assertOk()->assertJsonPath('redirect', route('reset.password', ['email' => $email]));
        Mail::assertSent(EmailCode::class, fn ($mail) => $mail->hasTo($email) && $mail->forReset && $mail->name === 'Sir Bilal');
        $code = $this->teacherCode();

        $this->postJson('/verify-reset-password-otp', ['email' => $email, 'otp' => $code === '111111' ? '222222' : '111111'])->assertStatus(422);
        $this->postJson('/update-reset-password', $new)->assertForbidden();
        $this->postJson('/verify-reset-password-otp', ['email' => $email, 'otp' => $code])->assertOk()->assertJsonPath('email', $email);
        $this->postJson('/update-reset-password', $new)->assertOk();
        $this->postJson('/update-reset-password', $new)->assertForbidden();

        $this->assertDatabaseMissing('sessions', ['id' => 'old']);
        $this->postJson('/login-auth', ['email' => $email, 'password' => self::NEW])->assertOk()->assertJsonPath('redirect', route('teacher.dashboard'));
        // The code can't be used again.
        $this->postJson('/verify-reset-password-otp', ['email' => $email, 'otp' => $code])->assertStatus(422);
    }

    public function test_a_teacher_can_use_their_contact_email_and_is_told_their_login(): void
    {
        $teacher = $this->makeTeacher('Miss Sana');
        TeacherProfile::create(['teacher_id' => $teacher->id, 'name' => 'Miss Sana', 'email' => 'sana@example.test']);

        $this->postJson('/forgot-password', ['email' => 'Sana@example.test'])->assertStatus(422); // sqlite compares case
        $this->postJson('/forgot-password', ['email' => 'sana@example.test'])->assertOk();
        Mail::assertSent(EmailCode::class, fn ($mail) => $mail->hasTo('sana@example.test'));
        $this->postJson('/verify-reset-password-otp', ['email' => 'sana@example.test', 'otp' => $this->teacherCode()])->assertOk()->assertJsonPath('email', $teacher->user->email);

        // Someone who lists a student's address as their contact can't reset that student.
        $student = $this->makeStudent();
        $teacher->profile()->update(['email' => $student->email]);
        $this->postJson('/forgot-password', ['email' => $student->email])->assertOk();
        $this->assertDatabaseHas('student_user_otps', ['student_id' => $student->id, 'type' => 'reset_password']);
    }

    public function test_teacher_codes_have_the_same_limits_as_student_codes(): void
    {
        $teacher = $this->makeTeacher();
        $email = $teacher->user->email;
        $again = fn () => $this->postJson('/resend-code', ['email' => $email, 'type' => 'reset_password']);

        $again()->assertOk();
        $first = $this->teacherCode();
        $again()->assertOk();
        Mail::assertSentCount(1); // within a minute
        $this->travel(61)->seconds();
        $again()->assertOk();
        $this->assertSame($first, $this->teacherCode());

        $wrong = $first === '111111' ? '222222' : '111111';
        foreach (range(1, 6) as $i) {
            $this->postJson('/verify-reset-password-otp', ['email' => $email, 'otp' => $wrong])->assertStatus(422);
        }
        $this->postJson('/verify-reset-password-otp', ['email' => $email, 'otp' => $first])->assertStatus(422)
            ->assertJsonPath('message', 'That code was entered wrongly too many times. We have emailed you a new one.');
        $this->postJson('/verify-reset-password-otp', ['email' => $email, 'otp' => $this->teacherCode()])->assertOk();

        $again()->assertOk();
        $this->travel(11)->minutes();
        $this->postJson('/verify-reset-password-otp', ['email' => $email, 'otp' => $this->teacherCode()])->assertStatus(422)
            ->assertJsonPath('message', 'That code has expired. We have emailed you a new one.');

        $teacher->update(['is_active' => false]);
        $this->postJson('/forgot-password', ['email' => $email])->assertStatus(422)->assertJsonPath('message', 'Your account is inactive. Please contact the academy.');
        $this->postJson('/forgot-password', ['email' => 'nobody@example.test'])->assertStatus(422)->assertJsonPath('message', 'No account found with that email.');
    }
}
