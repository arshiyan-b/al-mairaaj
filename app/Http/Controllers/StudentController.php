<?php

namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

use App\Services\BatchService;
use App\Services\BatchEnrollmentService;
use App\Services\JitsiTokenService;
use App\Services\LiveClassesService;
use App\Services\LiveClassEnrollmentService;
use App\Services\ReferralService;
use App\Services\StudentService;
use App\Services\WalletService;
use App\Services\WalletTransactionService;

use App\Models\Student;
use App\Models\LiveClass;
use App\Models\StudentWallet;

class StudentController extends Controller
{
    protected $batchService;
    protected $batchEnrollmentService;
    protected $jitsiTokenService;
    protected $liveClassesService;
    protected $liveClassEnrollmentService;
    protected $walletService;
    protected $walletTransactionService;

    public function __construct(
        BatchService $batchService,
        BatchEnrollmentService $batchEnrollmentService,
        JitsiTokenService $jitsiTokenService,
        LiveClassesService $liveClassesService,
        LiveClassEnrollmentService $liveClassEnrollmentService,
        WalletService $walletService,
        WalletTransactionService $walletTransactionService,
    ) {
        $this->batchService = $batchService;
        $this->batchEnrollmentService = $batchEnrollmentService;
        $this->jitsiTokenService = $jitsiTokenService;
        $this->liveClassesService = $liveClassesService;
        $this->liveClassEnrollmentService = $liveClassEnrollmentService;
        $this->walletService = $walletService;
        $this->walletTransactionService = $walletTransactionService;
    }

    public function dashboard()
    {
        return view('student.dashboard', ['user' => auth()->user()]);
    }
    public function courses()
    {
        return view('student.courses.index', ['user' => auth()->user()]);
    }
    public function live_classes()
    {
        return view('student.live_classes.index');
    }
    public function browse_live_classes()
    {
        return view('student.live_classes.browse');
    }
    public function live_class_batch($id)
    {
        $batchTitle = $this->batchService->getBatchTitle($id);
        return view('student.live_classes.batch', compact('batchTitle'));
    }
    public function live_class_recording()
    {
        return view('student.live_classes.recording');
    }
    public function live_class_enroll($id, ReferralService $referrals)
    {
        $liveClassTitle = $this->liveClassesService->getLiveClassTitle($id);

        if (! $this->liveClassesService->hasActiveTeacher($id)) {
            return redirect()->back()->with('error', '"' . $liveClassTitle . '" is not open for enrollment right now.');
        }

        $this->liveClassEnrollmentService->addIncludedClasses(auth()->user()->student);

        $student = auth()->user()->student;
        $already = redirect()->back()->with('success', 'You are already enrolled in "' . $liveClassTitle . '".');
        if ($this->liveClassEnrollmentService->isEnrolled($id, $student->id)) {
            return $already;
        }

        $liveClass = LiveClass::findOrFail($id);
        if (! $liveClass->canEnroll()) {
            return redirect()->back()->with('error', 'Enrollment for "' . $liveClassTitle . '" is closed.');
        }

        // A class that only belongs to whole-batch batches isn't sold on its own, but a free one is open to all.
        if (! $liveClass->is_free && ! $liveClass->batches()->where('charge_per', 'class')->exists()) {
            return redirect()->back()->with('error', '"' . $liveClassTitle . '" is part of a batch. Please enroll in the batch to attend it.');
        }

        $canEnroll = $this->liveClassesService->checkAuthenticatedStudentWalletBalanceForLiveClass($id);

        if (!$canEnroll) {
            return redirect()
                ->route('student.wallet')
                ->with('error', 'Insufficient wallet balance to enroll in "' . $liveClassTitle . '". Please top up your wallet.');
        }

        $walletId = $this->walletService->walletFor($student)->id;

        // Enrolled and paid, or neither.
        $enrolled = DB::transaction(function () use ($id, $student, $walletId, $liveClass, $liveClassTitle, $referrals) {
            // Holding the wallet makes a double click wait here, then find the enrollment.
            $wallet = StudentWallet::lockForUpdate()->findOrFail($walletId);
            if ($this->liveClassEnrollmentService->isEnrolled($id, $student->id)) {
                return false;
            }

            $cost = LiveClass::findOrFail($id)->cost();
            $liveClassEnrollment = $this->liveClassEnrollmentService->create($id, $student->id);
            if ($cost > 0) {
                $this->walletTransactionService->debitForAuthenticatedStudentLiveClassEnrollment(
                    $wallet,
                    $liveClassEnrollment->id,
                    $cost,
                    'live_class_enrollment',
                    'wallet',
                    'completed',
                    'Live class enrollment: ' . $liveClassTitle
                );
                $this->batchEnrollmentService->joinThroughClass($student, $liveClass);
                $referrals->rewardReferrerOf($student);
            }

            return true;
        });

        return $enrolled ? redirect()
            ->back()
            ->with('success', 'You have successfully enrolled in "' . $liveClassTitle . '".') : $already;
    }
    public function live_classes_batch_enroll($id)
    {
        abort_unless($this->batchService->getBatch($id)->teacher?->isActive(), 404);

        $batch = $this->batchService->getBatch($id);
        $student = auth()->user()->student;
        $page = redirect()->route('student.live_class_batch', $id);

        if ($this->batchEnrollmentService->isStudentEnrolled($student->id, $batch->id)) {
            return $page->with('success', 'You are already enrolled in "' . $batch->title . '".');
        }

        if (! $batch->coversClasses()) {
            return $page->with('error', 'Pay for at least one class to join "' . $batch->title . '".');
        }

        if ($this->walletService->walletFor($student)->balance < $batch->price) {
            return $page->with('error', 'Your wallet balance is too low to enroll in "' . $batch->title . '". Please top up your wallet.');
        }

        $this->batchEnrollmentService->join($student, $batch);

        return $page->with('success', 'You have successfully enrolled in "' . $batch->title . '".');
    }
    public function boards()
    {
        return view('student.boards.index');
    }
    public function subjects()
    {
        return view('student.subjects.index');
    }
    public function simulators()
    {
        return view('student.simulators.index');
    }
    public function books()
    {
        return view('student.books.index');
    }
    public function past_papers()
    {
        return view('student.past_papers.index');
    }
    public function teachers()
    {
        return view('student.teachers.index');
    }
    public function teacher()
    {
        return view('student.teachers.profile');
    }
    public function profile()
    {
        return view('student.profile.index');
    }
    public function profile_update(Request $request, StudentService $students)
    {
        $request->validate([
            'first_name' => 'required|string|max:255',
            'middle_name' => 'nullable|string|max:255',
            'last_name' => 'required|string|max:255',
            'father_name' => 'required|string|max:255',
            'phone_number' => 'nullable|string|max:20',
            'whatsapp_number' => 'nullable|string|max:20',
            'date_of_birth' => 'nullable|date|before:today',
            'address' => 'nullable|string|max:500',
            'city' => 'nullable|string|max:255',
            'country' => 'nullable|string|max:255',
        ]);

        $student = Student::where('user_id', auth()->id())->first();

        if (!$student) {
            return response()->json(['status' => 'error', 'message' => 'Student profile not found.'], 404);
        }

        $student->update($request->only(StudentService::PROFILE_FIELDS));

        return response()->json([
            'status' => 'success',
            'message' => 'Profile updated successfully!',
            'profile' => $students->profile($student->fresh()),
        ]);
    }
    public function wallet()
    {
        return view('student.wallet.index');
    }
    public function topup()
    {
        return view('student.wallet.topup');
    }
    public function withdraw()
    {
        return view('student.wallet.withdraw');
    }
    public function redeem_voucher()
    {
        
    }
    public function join(
        Request $request,
        JitsiTokenService $jitsiTokenService
    ) {
        $request->validate([
            'live_class_id' => [
                'required',
                'integer',
                'exists:live_classes,id',
            ],
        ]);

        $user = $request->user();

        if (!$user || !$user->student) {
            return response()->json([
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $liveClass = LiveClass::with('meetingDetail')
            ->findOrFail($request->live_class_id);

        /*
         * Check enrollment
         */
        $isEnrolled = $liveClass->enrollments()
            ->where('student_id', $user->student->id)
            ->where('status', 'enrolled')
            ->exists();

        if (!$isEnrolled) {
            return response()->json([
                'message' => 'You are not enrolled in this live class.',
            ], 403);
        }

        if ($liveClass->isClosed()) {
            return response()->json([
                'message' => $liveClass->status === 'canceled'
                    ? 'This class was canceled.'
                    : 'This class has ended.',
            ], 403);
        }

        /*
         * Check meeting details
         */
        if (!$liveClass->meetingDetail?->link) {
            return response()->json([
                'message' => 'Meeting is not available for this class.',
            ], 404);
        }

        /*
         * JITSI
         */
        if ($liveClass->meeting_provider === 'jitsi') {
            $tokenData = $jitsiTokenService->createTokenForStudent(
                liveClass: $liveClass,
                userId: $user->id,
                userName: $user->student->full_name,
                userEmail: $user->email,
            );

            return response()->json([
                'provider' => 'jitsi',
                'meeting_url' => $tokenData['meeting_url'],
            ]);
        }

        /*
         * ZOOM
         */
        if ($liveClass->meeting_provider === 'zoom') {
            return response()->json([
                'provider' => 'zoom',
                'meeting_url' => $liveClass->meetingDetail->link,
            ]);
        }

        return response()->json([
            'message' => 'Unsupported meeting provider.',
        ], 400);
    }
}