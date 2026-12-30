<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTopupRequestRequest;
use App\Http\Requests\StudentRedeemVoucherRequest;
use App\Http\Requests\TeacherStoreLiveClassRequest;
use App\Http\Requests\TeacherUpdateLiveClassRequest;

use App\Services\BatchService;
use App\Services\BatchEnrollmentService;
use App\Services\BoardService;
use App\Services\BookService;
use App\Services\CurriculumSubjectService;
use App\Services\GradeService;
use App\Services\LiveClassesService;
use App\Services\LiveClassEnrollmentService;
use App\Services\ChatService;
use App\Services\ReferralService;
use App\Services\StudentService;
use App\Services\TeacherService;
use App\Services\TopupRequestService;
use App\Services\VoucherService;
use App\Services\WalletService;
use App\Services\WalletTransactionService;

use App\Models\Batch;
use App\Models\Board;
use App\Models\Grade;
use App\Models\StudentWallet;
use App\Models\Book;
use App\Models\Subject;
use App\Models\Simulator;
use App\Models\TeacherProfile;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ApiController extends Controller
{
    public function __construct(
        protected BatchService $batchService,
        protected BatchEnrollmentService $batchEnrollmentService,
        protected BoardService $boardService,
        protected BookService $bookService,
        protected CurriculumSubjectService $curriculumSubjectService,
        protected GradeService $gradeService,
        protected LiveClassesService $liveClassesService,
        protected LiveClassEnrollmentService $liveClassEnrollmentService,
        protected StudentService $studentService,
        protected TeacherService $teacherService,
        protected TopupRequestService $topupRequestService,
        protected VoucherService $voucherService,
        protected WalletService $walletService,
        protected WalletTransactionService $walletTransactionService,
    ) {}
    public function student_dashboard_data()
    {
        $student = $this->studentService->getAuthenticatedStudent();

        if (!$student) {
            return response()->json(['status' => 'error', 'message' => 'Student profile not found.'], 404);
        }

        // Profile completion — mirrors the same fields used in profile_update
        $profileFields = [
            'first_name', 'middle_name', 'last_name', 'father_name',
            'phone_number', 'whatsapp_number', 'date_of_birth',
            'address', 'city', 'country',
        ];
        $filled = collect($profileFields)->filter(fn ($f) => !empty($student->$f))->count();
        $profileCompletion = round(($filled / count($profileFields)) * 100);

        // Wallet balance
        $wallet = $this->walletService->getAuthenticatedStudentWallet();

        // Recently added books (reusing the same eager-loaded relation as books-data)
        $recentBooks = Book::with(['curriculumSubject.grade.board'])
            ->latest()
            ->take(4)
            ->get();

        // Only classes this student is enrolled in, so every Join button works.
        $this->liveClassEnrollmentService->addIncludedClasses($student);
        $upcomingClasses = $this->liveClassesService->studentUpcomingClasses($student, 4)
            ->map(fn ($class) => $this->liveClassesService->forStudent($class));

        return response()->json([
            'student' => [
                'name' => trim("{$student->first_name} {$student->last_name}"),
                'profile_completion' => $profileCompletion,
            ],
            'wallet' => [
                'balance' => $wallet->balance ?? 0,
                'currency' => $wallet->currency ?? 'PKR',
            ],
            'recent_books' => $recentBooks,
            'upcoming_classes' => $upcomingClasses,
        ]);
    }
    public function student_profile_data(ReferralService $referrals)
    {
        $student = auth()->user()->student;

        return response()->json([
            'profile' => $this->studentService->profile($student),
            'referral' => $referrals->summary($student),
        ]);
    }
    public function student_wallet_data(ReferralService $referrals)
    {
        $referrals->rewardFor(auth()->user()->student); // before the balance is read
        $wallet = $this->walletService->walletFor(auth()->user()->student);

        return response()->json([
            'wallet' => [
                'balance' => (float) $wallet->balance,
                'currency' => $wallet->currency,
                'status' => $wallet->status,
            ],
            'transactions' => $this->walletTransactionService->page($wallet),
            'topups' => $this->topupRequestService->recentFor($wallet),
            'referral' => $referrals->summary(auth()->user()->student),
        ]);
    }

    public function student_wallet_transactions(Request $request)
    {
        $wallet = $this->walletService->walletFor(auth()->user()->student);

        return response()->json($this->walletTransactionService->page($wallet, $request->integer('before') ?: null));
    }

    public function student_redeem_voucher(StudentRedeemVoucherRequest $request)
    {
        $wallet = $this->walletService->walletFor(auth()->user()->student);
        $redemption = $this->voucherService->redeem($request->validated()['code'], $wallet);

        return response()->json(['amount' => (float) $redemption->voucher->discount_value]);
    }

    public function student_topup_request(StoreTopupRequestRequest $request)
    {
        $this->topupRequestService->create(
            $this->walletService->walletFor(auth()->user()->student),
            $request->validated(),
            $request->file('screenshot')
        );

        return response()->json([], 201);
    }
    public function student_withdraw_request(Request $request)
    {
       
    }
    public function student_subjects_data()
    {
        $curriculum_subjects = $this->curriculumSubjectService->getCurriculumSubjects();
        $grades = $this->gradeService->getGrades();
        $boards = $this->boardService->getBoards();

        return response()->json([
            'curriculum_subjects' => $curriculum_subjects,
            'grades' => $grades,
            'boards' => $boards,
        ]);
    }
    public function student_teachers_data()
    {   
        $curriculum_subjects = $this->curriculumSubjectService->getCurriculumSubjects();
        $grades = $this->gradeService->getGrades();
        $boards = $this->boardService->getBoards();
        $teachers = $this->teacherService->getTeachers();

        return response()->json([
            'curriculum_subjects' => $curriculum_subjects,
            'grades' => $grades,
            'boards' => $boards,
            'teachers' => $teachers,
        ]);
    }
    public function student_teacher_profile_data($id)
    {
        $teacher = $this->teacherService->getTeacher($id);
        $studentId = auth()->user()->student?->id;

        // Batches the student shares with this teacher, which is where they can chat.
        $myBatches = $teacher->batches()
            ->whereHas('enrollments', fn ($q) => $q->where('student_id', $studentId))
            ->get(['id', 'title'])->map(fn ($batch) => $batch->only('id', 'title'));

        return response()->json($teacher->toArray() + ['my_batches' => $myBatches]);
    }
    public function student_books_data()
    {
        $books = $this->bookService->getBooks();
        $curriculum_subjects = $this->curriculumSubjectService->getCurriculumSubjects();
        $grades = $this->gradeService->getGrades();
        $boards = $this->boardService->getBoards();

        return response()->json([
            'books' => $books,
            'curriculum_subjects' => $curriculum_subjects,
            'grades' => $grades,
            'boards' => $boards,
        ]);
    }
    public function student_live_classes_data(ChatService $chat)
    {
        $student = auth()->user()->student;
        $this->liveClassEnrollmentService->addIncludedClasses($student);
        $batches = $this->liveClassesService->studentBatches($student);
        $classes = $this->liveClassesService->studentClasses($student);
        $unread = $chat->unreadByBatch(auth()->user());

        return response()->json([
            'batches' => $batches->map(fn ($batch) => [
                'id' => $batch->id,
                'title' => $batch->title,
                'teacher' => $batch->teacher?->name,
                'for_classes' => $batch->curriculumSubjects->map->student_label,
                'classes_count' => $batch->live_classes_count,
                'unread' => $unread[$batch->id] ?? 0,
            ]),
            'classes' => $classes->map(function ($class) use ($batches) {
                // A class can be in two batches; show the one this student is in.
                $batch = $class->batches->first(fn ($b) => $batches->contains('id', $b->id)) ?? $class->batches->first();

                return $this->liveClassesService->forStudent($class) + [
                    'batch_id' => $batch?->id,
                    'batch' => $batch?->title,
                    'teacher' => $batch?->teacher?->name,
                ];
            }),
        ]);
    }

    public function browse_live_classes_data()
    {
        $batches = Batch::with([
            'teacher:id,name,is_active',
            'curriculumSubject:id,name,code,grade_id',
            'curriculumSubject.grade:id,name,board_id',
            'curriculumSubject.grade.board:id,name',
            'curriculumSubjects',
        ])
            ->whereIn('status', ['active', 'pending'])
            ->whereHas('teacher', fn ($q) => $q->active())
            ->get();

        $grades = $this->gradeService->getGrades();
        $boards = $this->boardService->getBoards();
        $curriculum_subjects = $this->curriculumSubjectService->getCurriculumSubjects();

        return response()->json([
            'batches' => $batches,
            'boards' => $boards,
            'grades' => $grades,
            'curriculum_subjects' => $curriculum_subjects,
            'enrolled_batch_ids' => $this->batchEnrollmentService->batchIds(auth()->user()->student->id),
        ]);
    }

    public function student_live_class_batch(ChatService $chat, $id)
    {
        $student = auth()->user()->student;
        $batch = $this->batchService->getBatch($id);
        $isEnrolled = $this->batchEnrollmentService->isStudentEnrolled($student->id, $batch->id);

        $this->liveClassEnrollmentService->addIncludedClasses($student);

        // Students already in the batch keep access to what they enrolled in.
        abort_unless($isEnrolled || $batch->teacher?->isActive(), 404);

        return response()->json([
            'batch' => [
                'id' => $batch->id,
                'title' => $batch->title,
                'description' => $batch->description,
                'status' => $batch->status,
                'teacher' => $batch->teacher ? [
                    'id' => $batch->teacher->id,
                    'name' => $batch->teacher->name,
                    'is_active' => $batch->teacher->isActive(),
                ] : null,
                'for_classes' => $batch->curriculumSubjects->map->student_label,
                'date_range' => $batch->date_range,
                'total_classes' => $batch->total_classes,
                'is_enrolled' => $isEnrolled,
                'covers_classes' => $batch->coversClasses(),
                'price' => (float) $batch->price,
                'materials_count' => $isEnrolled ? $batch->materials()->ready()->count() : 0,
                'unread' => $isEnrolled ? ($chat->unreadByBatch(auth()->user())[$batch->id] ?? 0) : 0,
            ],
            'live_classes' => $this->liveClassesService->getAuthenticatedStudentLiveClassesByBatchId($batch->id)
                ->map(fn ($class) => $this->liveClassesService->forStudent($class) + [
                    'price' => $class->cost(),
                    'is_free' => (bool) $class->is_free,
                    'is_enrolled' => (bool) $class->is_enrolled,
                ]),
            'wallet_balance' => (float) ($student->wallet?->balance ?? 0),
        ]);
    }

    public function teacher_dashboard_data()
    {
        $teacher = auth()->user()->teacher;

        abort_unless($teacher, 403);

        $classes = $teacher->allowed_classes()
            ->with('grade.board')
            ->get()
            ->filter(fn ($allowed) => $allowed->grade && $allowed->grade->board)
            ->map(fn ($allowed) => [
                'board_name' => $allowed->grade->board->name,
                'board_slug' => $allowed->grade->board->slug,
                'grade_name' => $allowed->grade->name,
                'grade_slug' => $allowed->grade->slug,
            ])
            ->unique(fn ($item) => $item['board_slug'] . '|' . $item['grade_slug'])
            ->values();

        return response()->json([
            'teacher' => $teacher,
            'classes' => $classes,
        ]);
    }

    public function teacher_live_class_batches_data($board, $grade)
    {
        $board = Board::where('slug', $board)->firstOrFail();
        $grade = Grade::where('board_id', $board->id)->where('slug', $grade)->firstOrFail();

        $batches = $this->batchService->getBatchFromAuthenticatedTeacherID($grade->id);

        return response()->json([
            'board' => $board,
            'grade' => $grade,
            'batches' => $batches,
        ]);
    }

    public function teacher_live_class_batch_data($id)
    {
        $batch = $this->batchService->getBatch($id);

        $teacher = auth()->user()->teacher;

        abort_unless(
            $teacher && $batch->teacher_id === $teacher->id,
            403
        );

        return response()->json(['batch' => [
            'id' => $batch->id,
            'title' => $batch->title,
            'description' => $batch->description,
            'for_classes' => $batch->curriculumSubjects->map->student_label,
            'date_range' => $batch->date_range,
            'total_classes' => $batch->total_classes,
            'price' => $batch->price,
            'covers_classes' => $batch->coversClasses(),
            'students_count' => $batch->enrollments()->count(),
            'materials_count' => $batch->materials()->ready()->count(),
            'live_classes' => $this->liveClassesService->getLiveClassesByBatchId($batch->id)
                ->map(fn ($class) => $this->liveClassesService->forStudent($class) + [
                    'is_free' => (bool) $class->is_free,
                    'has_ended' => $class->hasEnded(),
                ]),
        ]]);
    }

    public function teacher_live_class_data($id)
    {
        $liveClass = $this->liveClassesService->getLiveClass($id);
        $liveClass->load(['batches.teacher', 'batches.grade.board', 'batches.curriculumSubject', 'batches.curriculumSubjects', 'meetingDetail']);

        $teacher = auth()->user()->teacher;

        abort_unless(
            $liveClass->isTaughtBy($teacher),
            403
        );

        // The model hides meeting details unless a student is enrolled -
        // that gate doesn't apply to the class's own teacher, so it's
        // added back in explicitly here.
        $data = $liveClass->toArray();
        $data['meeting_provider'] = $liveClass->meeting_provider;
        $data['meeting_link'] = $liveClass->meetingDetail->link ?? null;
        $data['meeting_id'] = $liveClass->meetingDetail->meeting_id ?? null;
        $data['meeting_password'] = $liveClass->meetingDetail->password ?? null;
        $data['starts_at'] = $liveClass->startsAt()?->toIso8601String();
        $data['ends_at'] = $liveClass->endsAt()?->toIso8601String();

        return response()->json([
            'live_class' => $data,
        ]);
    }

    public function teacher_profile_data()
    {
        $teacher = auth()->user()->teacher;

        abort_unless($teacher, 403);

        $profile = $this->ensureTeacherProfile($teacher);

        return response()->json([
            'teacher' => $teacher,
            'profile' => $profile,
        ]);
    }

    public function teacher_profile_update(Request $request)
    {
        $teacher = auth()->user()->teacher;

        abort_unless($teacher, 403);

        $profile = $this->ensureTeacherProfile($teacher);

        $validated = $request->validate([
            'name' => 'required|string|max:50',
            'cnic' => 'required|string|max:15|unique:teacher_profiles,cnic,' . $profile->id,
            'gender' => 'required|in:male,female,other',
            'city' => 'required|string|max:50',
            'phone_number' => 'required|string|max:15',
            'whatsapp_number' => 'required|string|max:15',
            'email' => ['required', 'email', 'max:60', 'unique:teacher_profiles,email,' . $profile->id, $teacher->freeEmailRule()],
            'address' => 'required|string|max:120',
            'highest_degree' => 'required|string|max:45',
            'field_of_study' => 'required|string|max:65',
            'university' => 'required|string|max:75',
            'experience' => 'required|string|max:45',
            'resume' => 'nullable|file|mimes:pdf,doc,docx|max:5120',
            'picture' => 'nullable|image|max:3072',
        ], [
            'cnic.unique' => 'That CNIC is already registered with another profile.',
            'email.unique' => 'That email is already registered with another profile.',
            'resume.max' => 'Resume must be under 5MB.',
            'picture.max' => 'Picture must be under 3MB.',
        ]);

        $profile->fill(collect($validated)->except(['resume', 'picture'])->toArray());

        // The teacher's display name lives on both records, so keep them in sync.
        $teacher->update(['name' => $validated['name']]);

        if ($request->hasFile('resume')) {
            if ($profile->resume) {
                Storage::disk('public')->delete($profile->resume);
            }
            $profile->resume = $request->file('resume')->store('teacher_docs/resumes', 'public');
        }

        if ($request->hasFile('picture')) {
            if ($profile->picture) {
                Storage::disk('public')->delete($profile->picture);
            }
            $profile->picture = $request->file('picture')->store('teacher_docs/pictures', 'public');
        }

        $profile->save();

        return response()->json([
            'status' => 'success',
            'message' => 'Profile updated successfully!',
            'profile' => $profile->fresh(),
        ]);
    }

    /**
     * Teachers approved before the TeacherProfile table existed won't have
     * a row yet — seed one from their application/docs the first time it's
     * needed instead of leaving the profile page with nothing to show.
     */
    private function ensureTeacherProfile($teacher): TeacherProfile
    {
        if ($teacher->profile) {
            return $teacher->profile;
        }

        $application = $teacher->application;

        abort_unless($application, 403);

        $resume = $application->teacherDocs()->where('type', 'resume')->value('file_path');
        $picture = $application->teacherDocs()->where('type', 'picture')->value('file_path');

        return TeacherProfile::create([
            'teacher_id' => $teacher->id,
            'name' => $application->name,
            'cnic' => $application->cnic,
            'gender' => $application->gender,
            'city' => $application->city,
            'phone_number' => $application->phone_number,
            'whatsapp_number' => $application->whatsapp_number,
            'email' => $application->email,
            'address' => $application->address,
            'highest_degree' => $application->highest_degree,
            'field_of_study' => $application->field_of_study,
            'university' => $application->university,
            'experience' => $application->experience,
            'resume' => $resume,
            'picture' => $picture,
        ]);
    }

    public function teacher_wallet_data()
    {
        $teacher = auth()->user()->teacher;

        abort_unless($teacher, 403);

        $wallet = $teacher->wallet()->with('transactions')->first();

        if ($wallet) {
            $wallet->setRelation(
                'transactions',
                $wallet->transactions->sortByDesc('created_at')->values()
            );
        }

        return response()->json([
            'wallet' => $wallet,
        ]);
    }

    public function teacher_live_class_store(TeacherStoreLiveClassRequest $request)
    {
        $liveClass = $this->liveClassesService->create($request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'Live class created successfully.',
            'live_class' => $liveClass,
        ]);
    }

    public function teacher_live_class_update(TeacherUpdateLiveClassRequest $request, $live_class)
    {
        $liveClass = $this->liveClassesService->getLiveClass($live_class);
        $this->liveClassesService->update($liveClass, $request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'Live class updated successfully.',
        ]);
    }

    public function simulator_subjects_data()
    {
        $subjects = Subject::whereHas('simulators', function ($query) {
            $query->where('status', 'published');
        })->orderBy('name')->get();

        return response()->json([
            'subjects' => $subjects,
        ]);
    }

    public function simulators_by_subject_data($subject)
    {
        $subject = Subject::findOrFail($subject);

        $simulators = Simulator::where('subject_id', $subject->id)
            ->where('status', 'published')
            ->orderBy('sort_order')
            ->get();

        return response()->json([
            'subject' => $subject,
            'simulators' => $simulators,
        ]);
    }
}