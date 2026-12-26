<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\StudentWallet;
use App\Models\StudentWalletTransaction;
use App\Models\TopupRequest;
use App\Models\Voucher;
use App\Models\VoucherRedemption;
use App\Services\WalletTransactionService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class WalletTest extends TestCase
{
    use UsesTestSchema;

    private Student $student;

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
        Schema::dropIfExists('topup_requests');
        Schema::create('topup_requests', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('wallet_id');
            $t->decimal('amount', 12, 2);
            foreach (['payment_method', 'mobile_number', 'account_name', 'bank_name', 'bank_account_name', 'bank_account_number', 'screenshot', 'status', 'admin_note'] as $c) {
                $t->string($c)->nullable();
            }
            $t->timestamp('requested_at')->nullable();
            $t->timestamp('processed_at')->nullable();
            $t->unsignedBigInteger('processed_by')->nullable();
            $t->timestamps();
        });
        Schema::create('vouchers', function (Blueprint $t) {
            $t->id();
            $t->string('code');
            $t->string('discount_type');
            $t->decimal('discount_value', 10, 2);
            $t->string('status')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->timestamps();
        });
        Schema::create('voucher_redemptions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('voucher_id');
            $t->unsignedBigInteger('student_id');
            $t->timestamp('redeemed_at')->nullable();
        });
        foreach (['address', 'city', 'country', 'date_of_birth'] as $c) {
            if (! Schema::hasColumn('students', $c)) {
                Schema::table('students', fn (Blueprint $t) => $t->string($c)->nullable());
            }
        }
        $this->student = $this->makeStudent();
    }

    private function wallet(float $balance = 0): StudentWallet
    {
        return StudentWallet::create(['student_id' => $this->student->id, 'balance' => $balance, 'currency' => 'PKR', 'status' => 'active']);
    }

    private function voucher(array $data = []): Voucher
    {
        return Voucher::create($data + ['code' => 'WINTER500', 'discount_type' => 'fixed', 'discount_value' => 500]);
    }

    private function redeem(string $code = 'WINTER500')
    {
        return $this->actingAs($this->student->user)->postJson('/api/student/redeem-voucher', ['code' => $code]);
    }

    public function test_a_first_visit_creates_an_empty_wallet(): void
    {
        $this->actingAs($this->student->user)->getJson('/api/student/wallet-data')->assertOk()
            ->assertJson(['wallet' => ['balance' => 0, 'currency' => 'PKR'], 'transactions' => ['items' => [], 'has_more' => false], 'topups' => []]);
        $this->getJson('/api/student/wallet-data')->assertOk();
        $this->assertSame(1, StudentWallet::count());
    }

    public function test_transactions_come_newest_first_in_pages(): void
    {
        $wallet = $this->wallet();
        $other = StudentWallet::create(['student_id' => $this->makeStudent('Omar', 'Ali')->id, 'balance' => 0]);
        foreach (range(1, 45) as $i) {
            StudentWalletTransaction::create(['wallet_id' => $wallet->id, 'transaction_type' => 'debit', 'amount' => $i, 'description' => "No $i"]);
            StudentWalletTransaction::create(['wallet_id' => $other->id, 'transaction_type' => 'debit', 'amount' => $i, 'description' => 'Not mine']);
        }

        $page = $this->actingAs($this->student->user)->getJson('/api/student/wallet-data')->assertOk()->json('transactions');
        $this->assertNotNull($page['items'][0]['date']);
        $titles = [];
        while (true) {
            $titles = [...$titles, ...array_column($page['items'], 'title')];
            if (! $page['has_more']) {
                break;
            }
            $page = $this->getJson('/api/student/wallet-transactions?before='.end($page['items'])['id'])->assertOk()->json();
        }
        $this->assertSame(array_map(fn ($i) => "No $i", range(45, 1)), $titles);
    }

    public function test_a_voucher_adds_money_once(): void
    {
        $wallet = $this->wallet(100);
        $this->voucher();

        $this->redeem()->assertOk()->assertJson(['amount' => 500]);
        $this->assertEquals(600, $wallet->fresh()->balance);
        $this->redeem()->assertStatus(422)->assertJsonPath('errors.code.0', 'You have already redeemed this voucher.');
        $this->redeem('NOPE')->assertStatus(422)->assertJsonPath('errors.code.0', 'Invalid voucher code.');
        $this->assertEquals(600, $wallet->fresh()->balance);
        $this->assertSame(1, VoucherRedemption::count());
    }

    public function test_an_expired_voucher_is_refused(): void
    {
        $wallet = $this->wallet();
        $this->voucher(['expires_at' => now()->subDays(2)]);
        $this->voucher(['code' => 'TODAY', 'expires_at' => now()->startOfDay()]);
        Voucher::create(['code' => 'OFF', 'discount_type' => 'fixed', 'discount_value' => 5])->forceFill(['status' => 'inactive'])->save();

        $this->redeem()->assertStatus(422)->assertJsonPath('errors.code.0', 'This voucher has expired.');
        $this->redeem('OFF')->assertStatus(422);
        $this->assertEquals(0, $wallet->fresh()->balance);
        $this->redeem('TODAY')->assertOk(); // good until the end of its last day
    }

    public function test_sending_a_topup_request(): void
    {
        Storage::fake('private');
        $post = fn ($data) => $this->actingAs($this->student->user)->postJson('/api/student/topup-request', $data);
        $data = ['amount' => 1500, 'payment_method' => 'easypaisa', 'mobile_number' => '0300 1234567', 'account_name' => 'Ayesha'];

        $post($data)->assertStatus(422)->assertJsonPath('errors.screenshot.0', 'Please upload a payment screenshot.');
        $post($data + ['screenshot' => UploadedFile::fake()->create('a.jpg', 100, 'image/jpeg')])->assertCreated();
        $this->getJson('/api/student/wallet-data')->assertJsonPath('topups.0.amount', 1500)->assertJsonPath('topups.0.status', 'pending');
        Storage::disk('private')->assertExists(TopupRequest::sole()->screenshot);
    }

    public function test_a_topup_is_approved_only_once(): void
    {
        $wallet = $this->wallet();
        $request = TopupRequest::create(['wallet_id' => $wallet->id, 'amount' => 1000, 'payment_method' => 'bank', 'status' => 'pending']);
        $route = collect(app('router')->getRoutes())->first(fn ($r) => $r->getName() === 'admin.top-up.request.update-status');
        $decide = fn ($status) => $this->actingAs($this->makeUser('admin', 'Admin'))
            ->call($route->methods()[0], route('admin.top-up.request.update-status', $request->id), ['status' => $status]);

        $decide('approved')->assertSessionHas('success');
        $decide('approved')->assertSessionHas('error');
        $decide('rejected')->assertSessionHas('error');
        $this->assertEquals(1000, $wallet->fresh()->balance);
        $this->assertSame('approved', $request->fresh()->status);
        $this->assertSame(1, StudentWalletTransaction::count());
    }

    public function test_payments_use_the_current_balance_and_never_go_below_zero(): void
    {
        $wallet = $this->wallet(500);
        $service = app(WalletTransactionService::class);
        $stale = StudentWallet::find($wallet->id);
        $service->credit($wallet, 300, 'topup');
        $service->debitForAuthenticatedStudentLiveClassEnrollment($stale, 1, 700, 'live_class_enrollment', 'wallet');
        $this->assertEquals(100, $wallet->fresh()->balance);

        try {
            $service->debitForAuthenticatedStudentLiveClassEnrollment($stale, 2, 200, 'live_class_enrollment', 'wallet');
            $this->fail('Paid with money that is not there.');
        } catch (HttpException $e) {
            $this->assertSame(402, $e->getStatusCode());
        }
        $this->assertEquals(100, $wallet->fresh()->balance);
    }

    public function test_the_profile_shows_and_saves_only_the_students_own_details(): void
    {
        $this->actingAs($this->student->user);
        $profile = $this->getJson('/api/student/profile-data')->assertOk()->assertJsonPath('referral.code', $this->student->referral_code)->json('profile');
        $this->assertArrayNotHasKey('otp_verified', $profile);

        $data = ['first_name' => 'Ayesha', 'last_name' => 'Khan', 'father_name' => 'Imran Khan', 'city' => 'Lahore'];
        $this->postJson('/profile-update', ['date_of_birth' => now()->addYear()->toDateString()] + $data)->assertStatus(422)->assertJsonValidationErrors('date_of_birth');
        $this->postJson('/profile-update', $data + ['email' => 'x@example.test', 'otp_verified' => 0])->assertOk()->assertJsonPath('profile.city', 'Lahore');
        $this->assertSame($this->student->email, $this->student->fresh()->email);
    }

    public function test_clearing_redemptions_takes_the_money_back_but_never_below_zero(): void
    {
        Storage::fake('local');
        $wallet = $this->wallet(100);
        $this->voucher();
        $this->redeem()->assertOk();
        $spender = $this->makeStudent('Omar', 'Ali');
        $spent = StudentWallet::create(['student_id' => $spender->id, 'balance' => 0]);
        $this->actingAs($spender->user)->postJson('/api/student/redeem-voucher', ['code' => 'WINTER500'])->assertOk();
        $spent->fresh()->update(['balance' => 120]);
        Voucher::query()->update(['discount_value' => 900]); // edited later: only take what was given

        $this->artisan('vouchers:clear-redemptions')->assertSuccessful();
        $this->assertSame(2, VoucherRedemption::count());
        $this->assertEquals(600, $wallet->fresh()->balance);

        $this->artisan('vouchers:clear-redemptions --force')->assertSuccessful();
        $this->assertSame(0, VoucherRedemption::count());
        $this->assertEquals(100, $wallet->fresh()->balance);
        $this->assertEquals(0, $spent->fresh()->balance);
        $this->assertCount(1, Storage::disk('local')->files());
        $this->assertDatabaseHas('student_wallet_transactions', ['wallet_id' => $spent->id, 'type' => 'voucher_reversal', 'amount' => 120]);

        // Nothing left, so running it again changes nothing.
        $this->artisan('vouchers:clear-redemptions --force')->assertSuccessful();
        $this->assertEquals(100, $wallet->fresh()->balance);
    }
}
