<?php

namespace Tests\Feature;

use App\Mail\ReferralRewardAdded;
use App\Models\Batch;
use App\Models\BatchEnrollment;
use App\Models\LiveClass;
use App\Models\LiveClassEnrollment;
use App\Models\ReferralReward;
use App\Models\ReferralSetting;
use App\Models\Student;
use App\Models\StudentWallet;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ReferralRewardTest extends TestCase
{
    use UsesTestSchema;

    private Student $referrer;
    private Batch $batch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSchema();
        Mail::fake();
        $this->setUpBatchSchema();
        (require database_path('migrations/2026_12_24_100000_create_batch_curriculum_subject_table.php'))->up();
        $this->setUpClassSchema();
        Schema::table('student_wallets', function (Blueprint $t) {
            $t->string('currency')->nullable();
            $t->string('status')->nullable();
        });
        Schema::create('student_wallet_transactions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('wallet_id');
            $t->unsignedBigInteger('enrollment_id')->nullable();
            foreach (['type', 'transaction_type', 'payment_method', 'description', 'status'] as $c) {
                $t->string($c)->nullable();
            }
            $t->decimal('amount', 12, 2);
            $t->decimal('balance_after', 12, 2)->nullable();
            $t->timestamps();
        });
        Schema::table('topup_requests', function (Blueprint $t) {
            $t->unsignedBigInteger('wallet_id')->nullable();
            $t->timestamp('processed_at')->nullable();
        });

        $subject = $this->makeSubject('CAIE', 'O Level', '5054');
        $this->batch = Batch::createForClasses(['title' => 'Physics', 'teacher_id' => $this->makeTeacher()->id], [$subject->id], $subject->grade_id);
        $this->referrer = $this->makeStudent('Sara', 'Malik');
    }

    private function friend(?string $joined = null): Student
    {
        $friend = $this->makeStudent('Omar', 'Ali');
        $friend->forceFill(['referred_by_id' => $this->referrer->id, 'created_at' => $joined ?? now()->addMinute()])->save();
        StudentWallet::create(['student_id' => $friend->id, 'balance' => 5000]);

        return $friend->fresh();
    }

    private function pays(Student $student, int $price = 300): void
    {
        $class = LiveClass::create(['title' => 'Forces', 'class_date' => '2027-01-10', 'start_time' => '17:00', 'end_time' => '18:00', 'status' => 'scheduled', 'price' => $price]);
        $class->batches()->attach($this->batch->id);
        $route = collect(app('router')->getRoutes())->first(fn ($r) => str_ends_with($r->getActionName(), 'StudentController@live_class_enroll'));
        $this->actingAs($student->user->fresh())
            ->call($route->methods()[0], route($route->getName(), $class->id))
            ->assertSessionHas('success');
    }

    /** Each friend buys a batch of their own, with a single class. */
    private function paysForABatch(Student $student): void
    {
        $this->batch = $this->newBatch();
        $this->pays($student);
    }

    private function newBatch(array $data = []): Batch
    {
        return Batch::createForClasses($data + ['title' => 'Physics', 'teacher_id' => $this->batch->teacher_id], [$this->batch->curriculum_subject_id], $this->batch->grade_id);
    }

    private function buy(Student $student, LiveClass $class): void
    {
        $this->actingAs($student->user->fresh())->post("/live-class-enroll/{$class->id}")->assertSessionHas('success');
    }

    private function openWallet(): void
    {
        $this->actingAs($this->referrer->user)->getJson('/api/student/wallet-data')->assertOk();
    }

    private function approveAll(): void
    {
        ReferralReward::where('status', 'pending')->get()->each(fn ($reward) => app(\App\Services\ReferralService::class)->approve($reward));
    }

    /** The referrer's balance once an admin has approved whatever is waiting. */
    private function balance(): float
    {
        $this->approveAll();

        return (float) StudentWallet::where('student_id', $this->referrer->id)->value('balance');
    }

    public function test_the_referrer_is_paid_once_after_the_friends_first_paid_batch(): void
    {
        $friend = $this->friend();
        $this->pays($friend, 0);
        $this->assertEquals(0, $this->balance());

        $this->pays($friend);
        $this->pays($friend);
        $this->assertEquals(1000, $this->balance());
        $this->assertEquals(4400, $friend->wallet->fresh()->balance);

        $this->actingAs($this->referrer->user)->getJson('/api/student/wallet-data')->assertOk()
            ->assertJsonPath('referral.reward', ['amount' => 1000, 'limit' => 3, 'earned_count' => 1, 'earned_total' => 1000, 'pending_total' => 0, 'used_up' => false])
            ->assertJsonPath('referral.friends.0.earned', 1000)
            ->assertJsonPath('transactions.items.0.title', 'Referral reward: Omar A.');
    }

    public function test_the_limit_is_three_by_default_and_can_be_raised(): void
    {
        foreach (range(1, 4) as $i) {
            $this->paysForABatch($last = $this->friend());
        }
        $this->assertEquals(3000, $this->balance());

        ReferralSetting::current()->update(['max_rewards' => 4, 'reward_amount' => 500]);
        $this->pays($last);
        $this->assertEquals(3500, $this->balance());
    }

    public function test_friends_from_before_launch_do_not_count(): void
    {
        $old = $this->friend('2026-01-01 00:00:00');
        $this->pays($old);
        $this->assertSame(0, ReferralReward::count());
    }

    private function registerWithCode(string $email)
    {
        auth()->logout();

        return $this->postJson('/register-auth', [
            'first_name' => 'New', 'last_name' => 'Student', 'father_name' => 'Father',
            'email' => $email, 'phone' => '+923001234567', 'whatsapp' => '+923001234567',
            'password' => 'Secret@123', 'password_confirmation' => 'Secret@123',
            'referral_code' => strtolower($this->referrer->referral_code),
        ]);
    }

    public function test_a_code_stops_working_once_its_owner_has_every_reward(): void
    {
        foreach (range(1, 2) as $i) {
            $this->paysForABatch($this->friend());
        }
        $this->registerWithCode('third@example.test')->assertOk();

        $this->paysForABatch($this->friend());
        $this->registerWithCode('late@example.test')->assertStatus(422)
            ->assertJsonPath('errors.referral_code.0', 'This referral code has already been used. Please enter another code, or leave the field empty.');
        $this->assertDatabaseMissing('students', ['email' => 'late@example.test']);
        $this->actingAs($this->referrer->user)->getJson('/api/student/wallet-data')->assertJsonPath('referral.reward.used_up', true);

        // Raising the limit opens the code again.
        ReferralSetting::current()->update(['max_rewards' => 4]);
        $this->registerWithCode('late@example.test')->assertOk();
    }

    public function test_codes_keep_working_when_the_limit_is_zero(): void
    {
        ReferralSetting::current()->update(['max_rewards' => 0]);
        $this->registerWithCode('new@example.test')->assertOk();
    }

    public function test_no_reward_without_a_referrer_or_when_set_to_zero(): void
    {
        $alone = $this->makeStudent();
        StudentWallet::create(['student_id' => $alone->id, 'balance' => 5000]);
        $this->pays($alone);
        ReferralSetting::current()->update(['reward_amount' => 0]);
        $this->pays($this->friend());
        $this->assertSame(0, ReferralReward::count());
    }

    public function test_only_admins_can_change_the_settings(): void
    {
        $data = ['reward_amount' => 750, 'max_rewards' => 5];
        $this->actingAs($this->referrer->user)->put('/admin/referrals', $data);
        $this->assertEquals(1000, ReferralSetting::current()->reward_amount);

        $admin = $this->makeUser('admin', 'Admin');
        $this->pays($this->friend());
        $this->actingAs($admin)->get('/admin/referrals')->assertOk()->assertSee('Referral settings')->assertDontSee('Which friends count')->assertSee('Sara Malik');
        $this->put('/admin/referrals', ['reward_amount' => -1] + $data)->assertSessionHasErrors('reward_amount');
        $this->put('/admin/referrals', $data)->assertSessionHas('success');
        $settings = ReferralSetting::current();
        $this->assertEquals([750, 5], [$settings->reward_amount, $settings->max_rewards]);
    }

    private function wholeBatch(int $price = 2000): Batch
    {
        $this->batch->update(['charge_per' => 'batch', 'price' => $price]);

        return $this->batch;
    }

    private function addClass(string $title = 'Forces', int $price = 300): LiveClass
    {
        $class = LiveClass::create(['title' => $title, 'class_date' => '2027-01-10', 'start_time' => '17:00', 'end_time' => '18:00', 'status' => 'scheduled', 'price' => $price]);
        $class->batches()->attach($this->batch->id);

        return $class;
    }

    public function test_joining_a_whole_batch_charges_once_and_opens_every_class(): void
    {
        $batch = $this->wholeBatch();
        $this->addClass();
        $friend = $this->friend();
        $this->actingAs($friend->user);

        // Its classes can't be bought one by one.
        $this->post('/live-class-enroll/'.$this->addClass('Cheap', 0)->id)->assertSessionHas('error');
        $this->assertSame(0, LiveClassEnrollment::count());

        $this->post("/live-class-batch-enroll/{$batch->id}")->assertSessionHas('success');
        $this->post("/live-class-batch-enroll/{$batch->id}")->assertSessionHas('success');
        $this->assertEquals(3000, $friend->wallet->fresh()->balance);
        $this->assertSame(1, BatchEnrollment::count());
        $this->assertDatabaseHas('student_wallet_transactions', ['type' => 'batch_enrollment', 'amount' => 2000, 'transaction_type' => 'debit']);
        $this->assertEquals(1000, $this->balance()); // the friend who referred them

        // A class added later is included too, for free, and only once.
        $this->addClass('Waves');
        foreach ([1, 2] as $visit) {
            $this->getJson("/api/student/live-class-batch/{$batch->id}")->assertOk()
                ->assertJsonPath('live_classes.*.is_enrolled', [true, true, true]);
        }
        $this->assertSame(3, LiveClassEnrollment::count());
        $this->assertEquals(3000, $friend->wallet->fresh()->balance);
    }

    public function test_a_low_balance_cannot_join_a_whole_batch(): void
    {
        $batch = $this->wholeBatch(9000);
        $friend = $this->friend();
        $this->actingAs($friend->user)->post("/live-class-batch-enroll/{$batch->id}")->assertSessionHas('error');
        $this->assertSame(0, BatchEnrollment::count());
        $this->assertEquals(5000, $friend->wallet->fresh()->balance);
    }

    public function test_paying_for_a_class_is_what_joins_a_batch_that_charges_by_class(): void
    {
        $friend = $this->friend();
        $free = $this->addClass('Free one');
        $free->update(['is_free' => true]);
        $class = $this->addClass('Paid one');
        $whole = $this->newBatch(['charge_per' => 'batch', 'price' => 2000]);
        $class->batches()->attach($whole->id); // shared with a batch that has to be bought
        $in = fn () => BatchEnrollment::where('student_id', $friend->id)->pluck('batch_id')->all();

        $this->actingAs($friend->user)->post("/live-class-batch-enroll/{$this->batch->id}")->assertSessionHas('error');
        $this->buy($friend, $free);
        $this->assertSame([], $in());
        $this->getJson("/api/student/live-class-batch/{$this->batch->id}")->assertJsonPath('batch.is_enrolled', false);

        $this->buy($friend, $class);
        $this->assertSame([$this->batch->id], $in());
        $this->getJson("/api/student/live-class-batch/{$this->batch->id}")->assertJsonPath('batch.is_enrolled', true);
        $this->buy($friend, $this->addClass('Another'));
        $this->assertCount(1, $in());
    }

    public function test_the_command_takes_out_students_who_never_paid_for_a_class(): void
    {
        $paid = $this->friend();
        $this->buy($paid, $this->addClass());
        $unpaid = $this->makeStudent('Zain', 'Shah');
        $whole = $this->newBatch(['charge_per' => 'batch', 'price' => 2000]);
        $this->enroll($unpaid, $this->batch);
        $this->enroll($unpaid, $whole);

        $this->artisan('batches:remove-unpaid-students')->expectsOutputToContain('Preview only')->assertSuccessful();
        $this->assertSame(3, BatchEnrollment::count());
        $this->artisan('batches:remove-unpaid-students', ['--force' => true])->assertSuccessful();
        $this->assertEqualsCanonicalizing([[$paid->id, $this->batch->id], [$unpaid->id, $whole->id]],
            BatchEnrollment::get()->map(fn ($e) => [$e->student_id, $e->batch_id])->all());
    }

    public function test_the_way_a_batch_charges_is_set_on_creation_and_fixed_once_someone_joins(): void
    {
        $subject = $this->batch->curriculum_subject_id;
        \Illuminate\Support\Facades\DB::table('allowed_classes')->insert(['teacher_id' => $this->batch->teacher_id, 'curriculum_subject_ids' => json_encode([$subject])]);
        $form = ['curriculum_subject_ids' => [$subject], 'teacher_id' => $this->batch->teacher_id, 'title' => 'Whole', 'start_date' => '2027-01-01', 'end_date' => '2027-03-01', 'total_classes' => 10, 'charge_per' => 'batch'];
        $this->actingAs($this->makeUser('admin', 'Admin'));
        $this->post('/admin/live_class_batches/caie/o-level/store', $form)->assertSessionHasErrors('price');
        $this->post('/admin/live_class_batches/caie/o-level/store', $form + ['price' => 2000])->assertSessionHasNoErrors();
        $batch = Batch::where('title', 'Whole')->first();
        $this->assertTrue($batch->coversClasses());
        $this->get('/admin/live_class_batches/caie/o-level')->assertOk()->assertSee('How students pay');

        $this->enroll($this->referrer, $batch);
        $url = "/admin/live_class_batches/caie/o-level/{$batch->id}";
        $this->get("$url/edit")->assertOk()->assertSee('already joined');
        $this->put($url, ['charge_per' => 'class', 'price' => 100] + $form)->assertSessionHasErrors('charge_per');
        $this->put($url, ['price' => 2500] + $form)->assertSessionHasNoErrors();
        $this->assertEquals([2500, 'batch'], [$batch->fresh()->price, $batch->fresh()->charge_per]);
    }

    public function test_the_referrer_gets_one_email_for_each_reward(): void
    {
        $friend = $this->friend();
        $this->pays($friend, 0);
        Mail::assertNothingSent();

        $this->pays($friend);
        Mail::assertNothingSent();
        $this->approveAll();
        $this->pays($friend);
        $this->approveAll();
        Mail::assertSent(ReferralRewardAdded::class, 1);
        Mail::assertSent(ReferralRewardAdded::class, function ($mail) {
            $mail->assertHasSubject('Rs. 1,000 has been added to your wallet');
            foreach (['Dear Sara', 'Omar A.', 'New balance: Rs. 1,000', '2 more friends'] as $text) {
                $mail->assertSeeInHtml($text);
            }

            return $mail->hasTo($this->referrer->email);
        });
    }

    public function test_a_broken_mail_server_does_not_undo_the_reward(): void
    {
        \Illuminate\Support\Sleep::fake();
        Mail::shouldReceive('to')->twice()->andThrow(new \RuntimeException('Mail server down'));
        $this->pays($friend = $this->friend());
        $this->actingAs($this->makeUser('admin', 'Admin'))->patch('/admin/referrals/'.ReferralReward::sole()->id.'/approve')->assertSessionHas('success');
        $this->assertEquals(1000, $this->balance());
        $this->assertEquals(4700, $friend->wallet->fresh()->balance);
    }

    public function test_no_email_when_the_enrollment_is_undone(): void
    {
        $friend = $this->friend();
        ReferralSetting::current()->update(['reward_amount' => 0]);
        $this->pays($friend);
        ReferralSetting::current()->update(['reward_amount' => 1000]);
        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($friend) {
                app(\App\Services\ReferralService::class)->rewardReferrerOf($friend);
                $this->assertSame(1, ReferralReward::count());
                throw new \RuntimeException('Payment failed');
            });
        } catch (\RuntimeException) {
        }
        app(\Illuminate\Support\Defer\DeferredCallbackCollection::class)->invoke();
        Mail::assertNothingSent();
        $this->assertSame(0, ReferralReward::count());
    }

    public function test_paying_for_some_classes_of_a_batch_is_not_enough(): void
    {
        $friend = $this->friend();
        [$one, $two] = [$this->addClass('One'), $this->addClass('Two')];
        $this->addClass('Free one')->update(['is_free' => true]);
        $this->addClass('Called off')->update(['status' => 'canceled']);

        $this->buy($friend, $one);
        $this->assertEquals(0, $this->balance());
        $this->actingAs($this->referrer->user)->getJson('/api/student/wallet-data')->assertJsonPath('referral.friends.0.waiting', true);

        $this->buy($friend, $two);
        $this->assertEquals(1000, $this->balance());
    }

    public function test_classes_still_to_be_added_count_until_the_batch_ends(): void
    {
        $this->batch->update(['total_classes' => 2, 'end_date' => now()->addMonth()->toDateString()]);
        $friend = $this->friend();
        $this->buy($friend, $this->addClass('One'));
        $this->openWallet();
        $this->assertEquals(0, $this->balance());

        // The second class never came.
        $this->batch->update(['end_date' => now()->subDays(2)->toDateString()]);
        $this->actingAs($this->referrer->user)->getJson('/api/student/wallet-data')->assertJsonPath('wallet.balance', 0)->assertJsonPath('referral.reward.pending_total', 1000);
        $this->openWallet();
        $this->assertSame(1, ReferralReward::count());
    }

    public function test_the_reward_comes_when_the_last_unpaid_class_is_canceled(): void
    {
        $friend = $this->friend();
        [$one, $two] = [$this->addClass('One'), $this->addClass('Two')];
        $this->buy($friend, $one);
        $two->update(['status' => 'canceled']);
        $this->actingAs($this->referrer->user)->getJson('/api/student/wallet-data')->assertJsonPath('referral.friends.0.pending', true);
        $this->assertEquals(1000, $this->balance());
    }

    public function test_classes_from_different_batches_do_not_add_up(): void
    {
        $friend = $this->friend();
        foreach ([1, 2] as $i) {
            $this->batch = $this->newBatch();
            $class = $this->addClass('Paid');
            $this->addClass('Not paid');
            $this->buy($friend, $class);
        }
        $this->assertSame(0, ReferralReward::count());
    }

    public function test_an_admin_makes_a_class_free_and_charges_for_it_again(): void
    {
        $class = $this->addClass();
        $friend = $this->friend();
        $admin = $this->makeUser('admin', 'Admin');
        $this->actingAs($friend->user)->put("/admin/live_class/{$class->id}/free", ['is_free' => 1]);
        $this->assertFalse($class->fresh()->is_free);

        $this->actingAs($admin)->put("/admin/live_class/{$class->id}/free", ['is_free' => 1])->assertSessionHas('success');
        $page = "/admin/live_class_batches/caie/o-level/{$this->batch->id}";
        $this->get($page)->assertOk()->assertSee('Stop free');
        $this->get("/admin/live_class/{$class->id}")->assertOk()->assertSee('live-classes/'.$class->id)->assertSee('Stop free');

        $this->actingAs($friend->user)->getJson("/api/student/live-class-batch/{$this->batch->id}")
            ->assertJsonPath('live_classes.0.is_free', true)->assertJsonPath('live_classes.0.price', 0);
        $this->buy($friend, $class);
        $this->assertEquals(5000, $friend->wallet->fresh()->balance);
        $this->assertDatabaseCount('student_wallet_transactions', 0);
        $this->assertSame(0, ReferralReward::count());

        $this->actingAs($admin)->put("/admin/live_class/{$class->id}/free", ['is_free' => 0]);
        $this->get($page)->assertSee('Make free');
        $this->assertEquals(300, $class->fresh()->cost());
        $this->assertSame(1, LiveClassEnrollment::count());
    }

    public function test_a_free_class_of_a_whole_batch_is_open_without_buying_the_batch(): void
    {
        $batch = $this->wholeBatch();
        $class = $this->addClass('Trial', 0);
        $class->update(['is_free' => true]);
        $paid = $this->addClass('Rest', 0);
        $poor = $this->makeStudent('Zain', 'Shah'); // has no wallet yet

        $this->buy($poor, $class);
        $this->post("/live-class-enroll/{$paid->id}")->assertSessionHas('error');
        $this->getJson("/api/student/live-class-batch/{$batch->id}")->assertJsonPath('batch.is_enrolled', false)
            ->assertJsonPath('live_classes.*.is_enrolled', [true, false]);

        // Buying the batch afterwards adds the rest.
        $friend = $this->friend();
        $this->buy($friend, $class);
        $this->post("/live-class-batch-enroll/{$batch->id}")->assertSessionHas('success');
        $this->assertSame(2, LiveClassEnrollment::where('student_id', $friend->id)->count());
        $this->assertEquals(1000, $this->balance());
    }

    public function test_a_teachers_edit_keeps_a_class_free_but_cannot_make_one_free(): void
    {
        $this->batch->update(['price' => 300]);
        $class = $this->addClass();
        $teacher = \App\Models\Teacher::find($this->batch->teacher_id)->user;
        $form = ['title' => 'Forces', 'class_date' => '2027-01-10', 'start_time' => '17:00', 'end_time' => '18:00', 'status' => 'scheduled', 'is_free' => 1];
        $this->actingAs($teacher)->putJson("/api/teacher/live-class-update/{$class->id}", $form)->assertOk();
        $this->assertFalse($class->fresh()->is_free);

        $class->update(['is_free' => true]);
        $this->putJson("/api/teacher/live-class-update/{$class->id}", ['is_free' => 0] + $form)->assertOk();
        $this->assertTrue($class->fresh()->is_free);
    }

    public function test_a_reward_reaches_the_wallet_only_after_an_admin_approves_it(): void
    {
        $friend = $this->friend();
        $admin = $this->makeUser('admin', 'Admin');
        $money = fn () => (float) StudentWallet::where('student_id', $this->referrer->id)->value('balance');

        $this->actingAs($admin)->get('/admin/referrals')->assertOk()->assertSee('bg-secondary">Incomplete', false)->assertDontSee('btn-primary">Approve', false);

        $this->pays($friend);
        $reward = ReferralReward::sole();
        $this->assertSame('pending', $reward->status);
        $this->assertEquals(0, $money());
        $this->actingAs($this->referrer->user)->getJson('/api/student/wallet-data')
            ->assertJsonPath('referral.friends.0.pending', true)->assertJsonPath('referral.friends.0.waiting', false)
            ->assertJsonPath('referral.friends.0.earned', null)->assertJsonPath('referral.reward.earned_count', 0);

        // Students can't approve their own.
        $this->patch("/admin/referrals/{$reward->id}/approve");
        $this->assertSame('pending', $reward->fresh()->status);

        // A later change of the amount doesn't touch what was already earned.
        ReferralSetting::current()->update(['reward_amount' => 50]);
        $this->actingAs($admin)->get('/admin/referrals')->assertSee('bg-warning">Pending', false)->assertSee('btn-primary">Approve', false)
            ->assertDontSee('bg-secondary">Incomplete', false)->assertSee('Referrals (1)');
        $this->patch("/admin/referrals/{$reward->id}/approve")->assertSessionHas('success');
        $this->patch("/admin/referrals/{$reward->id}/approve")->assertSessionHas('error');
        $this->assertEquals(1000, $money());
        $this->assertNotNull($reward->fresh()->approved_at);
        $this->get('/admin/referrals')->assertSee('bg-success">Approved', false)->assertDontSee('btn-primary">Approve', false);
    }

    public function test_pending_rewards_count_towards_the_limit(): void
    {
        ReferralSetting::current()->update(['max_rewards' => 1]);
        $this->paysForABatch($this->friend());
        $this->paysForABatch($this->friend());
        $this->assertSame(1, ReferralReward::count());
        $this->registerWithCode('late@example.test')->assertStatus(422);
    }

    public function test_the_admin_page_adds_rewards_that_became_due(): void
    {
        $friend = $this->friend();
        [$one, $two] = [$this->addClass('One'), $this->addClass('Two')];
        $this->buy($friend, $one);
        $two->update(['status' => 'canceled']);
        $this->actingAs($this->makeUser('admin', 'Admin'))->get('/admin/referrals')->assertSee('btn-primary">Approve', false);
    }

    public function test_enrollment_is_refused_once_the_class_is_closed(): void
    {
        $friend = $this->friend();
        $class = $this->addClass();
        $start = now('Asia/Karachi');
        foreach ([
            ['status' => 'canceled'],
            ['status' => 'completed'],
            ['status' => 'scheduled', 'class_date' => $start->copy()->subDay()->toDateString()],
        ] as $change) {
            $class->update($change);
            $this->actingAs($friend->user)->post("/live-class-enroll/{$class->id}")->assertSessionHas('error');
        }
        $this->assertSame(0, LiveClassEnrollment::count());
        $this->assertEquals(5000, $friend->wallet->fresh()->balance);

        $this->travelTo(\Carbon\Carbon::parse('2027-01-10 17:05', 'Asia/Karachi'));
        $class->update(['class_date' => '2027-01-10', 'start_time' => '17:00', 'end_time' => '18:00']);
        $this->assertTrue($class->fresh()->canEnroll());
        $this->travelTo(\Carbon\Carbon::parse('2027-01-10 17:11', 'Asia/Karachi'));
        $this->assertFalse($class->fresh()->canEnroll());
    }

    public function test_connecting_a_whole_batch_class_to_a_per_class_batch_gives_it_a_price(): void
    {
        $perClass = $this->newBatch(['price' => 300]);
        $this->wholeBatch();
        $class = $this->addClass('Shared', 0);
        $free = $this->addClass('Trial', 0);
        $free->update(['is_free' => true]);
        $service = app(\App\Services\LiveClassesService::class);
        $service->connectBatch($class, $perClass->id);
        $service->connectBatch($free, $perClass->id);
        $this->assertEquals(300, $class->fresh()->cost());
        $this->assertEquals(0, $free->fresh()->cost());
    }

    public function test_the_admin_sees_where_a_friends_money_came_from(): void
    {
        ReferralSetting::current()->update(['max_rewards' => 1]);
        $friend = $this->friend();
        $this->friend();
        app(\App\Services\WalletTransactionService::class)->credit($friend->wallet, 700, 'voucher');
        $this->pays($friend);
        $this->actingAs($this->makeUser('admin', 'Admin'))->get('/admin/referrals')->assertOk()
            ->assertSee('Paid Rs. 300 for classes.')->assertSee('Topped up Rs. 0, got Rs. 700 from vouchers and referrals.')
            ->assertSee('None: limit reached');
    }
}
