<?php

namespace Tests\Feature;

use App\Models\Student;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ReferralTest extends TestCase
{
    use UsesTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSchema();
        Mail::fake();
        config(['referral.academy_codes' => ['ALMAIRAAJ']]);
    }

    private function register(array $overrides = [])
    {
        return $this->postJson('/register-auth', $overrides + [
            'first_name' => 'New', 'last_name' => 'Student', 'father_name' => 'Father',
            'email' => 'new@example.test', 'phone' => '+923001234567', 'whatsapp' => '+923001234567',
            'password' => 'Secret@123', 'password_confirmation' => 'Secret@123',
        ]);
    }

    public function test_existing_and_new_students_have_codes(): void
    {
        $codes = [Student::first()->referral_code, $this->makeStudent()->referral_code];

        foreach ($codes as $code) {
            $this->assertMatchesRegularExpression('/^AM[A-Z2-9]{6}$/', $code);
        }
        $this->assertNotSame($codes[0], $codes[1]);
    }

    public function test_the_code_is_optional(): void
    {
        $this->register()->assertOk()->assertJson(['status' => 'success']);
        $this->register(['referral_code' => '', 'email' => 'blank@example.test'])->assertOk();

        foreach (['new@example.test', 'blank@example.test'] as $email) {
            $student = Student::where('email', $email)->first();
            $this->assertNull($student->referral_code_used);
            $this->assertNull($student->referred_by_id);
            $this->assertNotNull($student->referral_code);
        }
    }

    public function test_an_unknown_code_is_rejected(): void
    {
        $this->register(['referral_code' => 'NOPE1234'])->assertStatus(422)->assertJsonValidationErrors('referral_code');
        $this->assertDatabaseMissing('students', ['email' => 'new@example.test']);
    }

    public function test_registering_with_a_friends_code_links_them(): void
    {
        $friend = $this->makeStudent();

        // Typed in lower case with a stray space, as people do.
        $typed = strtolower(substr($friend->referral_code, 0, 4).' '.substr($friend->referral_code, 4));
        $this->register(['referral_code' => $typed])->assertOk()->assertJson(['status' => 'success']);

        $new = Student::where('email', 'new@example.test')->first();
        $this->assertSame($friend->id, $new->referred_by_id);
        $this->assertNotNull($new->referral_code);

        // Counts only once the friend has verified their email.
        $this->actingAs($friend->user)->getJson('/api/student/profile-data')
            ->assertOk()->assertJson(['referral' => ['code' => $friend->referral_code, 'count' => 0]]);
        $new->update(['otp_verified' => 1]);
        $this->getJson('/api/student/profile-data')
            ->assertJson(['referral' => ['count' => 1, 'friends' => [['name' => 'New S.']]]]);
    }

    public function test_registering_with_the_academy_code_has_no_referrer(): void
    {
        $this->register(['referral_code' => 'almairaaj'])->assertOk();

        $new = Student::where('email', 'new@example.test')->first();
        $this->assertNull($new->referred_by_id);
        $this->assertSame('ALMAIRAAJ', $new->referral_code_used);
    }
}
