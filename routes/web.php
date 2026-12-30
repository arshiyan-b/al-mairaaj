<?php
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AdminEmailController;
use App\Http\Controllers\BookController;
use App\Http\Controllers\ChatbotController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\CsvImportController;
use App\Http\Controllers\BatchMaterialController;
use App\Http\Controllers\ClassRecordingController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\JitsiController;
use App\Http\Controllers\TeacherMeetingController;
use App\Http\Controllers\LiveClassBatchController;
use App\Http\Controllers\LiveClassController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\TeacherController;
use App\Http\Controllers\AdminCourseController;
use App\Http\Controllers\RecordedLectureController;
use App\Http\Controllers\VideoController;
use App\Http\Controllers\WalletController;
use App\Http\Controllers\ReferralController;

Route::get('/', function () {
    return view('index');
});

Route::get('/register-as-a-teacher', [LoginController::class, 'teacher_register'])->name('teacher.register');
Route::post('/teacher-register', [LoginController::class, 'teacher_register_store'])->name('teacher.register.store');

Route::get('/register', [LoginController::class, 'register'])->name('register');
Route::post('/register-auth', [LoginController::class, 'register_authenticate'])->name('register.auth');

Route::get('/verify-otp', [LoginController::class, 'verify_otp'])->name('otp');
Route::post('/verify-otp-auth', [LoginController::class, 'verify_otp_authenticate'])->middleware('throttle:30,1,code-check')->name('otp.verify');
Route::post('/resend-code', [LoginController::class, 'resend_code'])->middleware('throttle:20,1,code-send')->name('code.resend');

// One-click "Verify Now" link sent in the OTP email - the signed URL itself
// (scoped to one OTP record, expiring alongside it) is the proof, so no
// manual code entry is needed.
Route::get('/verify-otp-link/{studentUserOtp}', [LoginController::class, 'verify_otp_link'])
    ->name('otp.verify.link'); // the signature is checked in the controller

Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
Route::post('/login-auth', [LoginController::class, 'authenticate'])->name('login.auth');

// Lets the SPA auth pages (login/register/otp/forgot-reset password) pull a
// fresh CSRF token right before they submit, instead of relying on the token
// baked into the page at initial load - which goes stale if the tab sits
// idle past the session lifetime, or is simply missing when the page was
// reached via client-side navigation from another auth page.
Route::get('/csrf-token', function () {
    return response()->json(['csrf_token' => csrf_token()]);
})->name('csrf.token');
Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

Route::get('/forgot-password', [LoginController::class, 'forgot_password'])->name('forgot.password');
Route::post('/forgot-password', [LoginController::class, 'send_forgot_password_otp'])->middleware('throttle:20,1,code-send')->name('forgot.password.submit');

Route::get('/reset-password', [LoginController::class, 'reset_password'])->name('reset.password'); 
Route::post('/verify-reset-password-otp', [LoginController::class, 'verify_reset_password_otp'])->middleware('throttle:30,1,code-check')->name('verify.reset.password.otp');
Route::post('/update-reset-password', [LoginController::class, 'update_reset_password'])
    ->name('update.reset.password');

Route::get('/chatbot', [ChatbotController::class, 'index'])->name('chatbot.index');

Route::middleware(['auth', 'role:admin'])->group(function () {

    Route::post('admin/logout', [LoginController::class, 'logout'])->name('admin.logout');

    Route::get('/admin/dashboard', [AdminController::class, 'dashboard'])->name('admin.dashboard');

    Route::get('/admin/students', [AdminController::class, 'student'])->name('admin.student');

    Route::get('/admin/emails/{audience}', [AdminEmailController::class, 'create'])->whereIn('audience', ['students', 'teachers'])->name('admin.emails.create');
    Route::post('/admin/emails/{audience}', [AdminEmailController::class, 'send'])->whereIn('audience', ['students', 'teachers'])->name('admin.emails.send');

    Route::get('/admin/teacher/applications', [AdminController::class, 'teacher_applications'])->name('admin.teacher.applications');
    Route::get('/admin/teacher/application/{application}', [AdminController::class, 'teacher_application_show'])->name('admin.teacher.application.show');
    Route::put('/admin/teacher/application/update/status/{application}', [AdminController::class, 'teacher_application_update_status'])->name('admin.teacher.application.status.update');


    Route::get('/admin/teachers', [AdminController::class, 'teacher'])->name('admin.teacher.index');
    Route::get('/admin/teachers/{teacher}', [AdminController::class, 'teacher_show'])->name('admin.teachers.show');
    Route::put('/admin/teacher/{teacher}/update', [AdminController::class, 'teacher_update'])->name('admin.teacher.update');
    Route::put('/admin/teacher/{teacher}/active', [AdminController::class, 'teacher_update_active'])->name('admin.teacher.active');
    Route::post('admin/teacher/{id}/assign-subjects', [AdminController::class, 'teacher_assign_subjects'])->name('admin.teacher.assign.subjects');
    Route::delete('admin/teacher/{id}/class-destroy', [AdminController::class, 'teacher_class_destroy'])->name('admin.teacher.class.destroy');
    Route::post('/admin/teacher/{id}/create-user', [AdminController::class, 'teacher_create_user'])->name('admin.teacher.create.user');
    Route::post('/admin/teacher/{teacher}/reset-password', [AdminController::class, 'teacher_reset_passport'])->name('admin.teacher.reset.password');
    Route::post('/admin/teachers/user', [AdminController::class, 'teacher_user'])->name('admin.teacher_user');

    Route::get('/admin/books', [BookController::class, 'index'])->name('admin.books.index');
    Route::post('/admin/books', [BookController::class, 'store'])->name('admin.books.store');
    Route::get('/admin/books/{book}', [BookController::class, 'show'])->name('admin.books.show');
    Route::get('/admin/books/{book}/edit', [BookController::class, 'edit'])->name('admin.books.edit');
    Route::put('/admin/books/{book}', [BookController::class, 'update'])->name('admin.books.update');
    Route::delete('/admin/books/{book}', [BookController::class, 'destroy'])->name('admin.books.destroy');
    Route::get('/admin/books/{book}/download', [BookController::class, 'download'])->name('admin.books.download');

    Route::get('/admin/recorded-courses', [AdminCourseController::class, 'index'])->name('admin.courses.index');
    Route::post('/admin/recorded-courses', [AdminCourseController::class, 'store'])->name('admin.courses.store');
    Route::put('/admin/recorded-courses/course-creators', [AdminCourseController::class, 'updateCourseCreators'])->name('admin.courses.creators.update');
    Route::put('/admin/teachers/{teacher}/course-permission', [AdminCourseController::class, 'updateTeacherCoursePermission'])->name('admin.teacher.course_permission.update');
    Route::get('/admin/recorded-courses/{course}', [AdminCourseController::class, 'show'])->name('admin.courses.show');
    Route::put('/admin/recorded-courses/{course}', [AdminCourseController::class, 'update'])->name('admin.courses.update');
    Route::delete('/admin/recorded-courses/{course}', [AdminCourseController::class, 'destroy'])->name('admin.courses.destroy');

    Route::post('/admin/recorded-courses/{course}/videos', [AdminCourseController::class, 'storeVideo'])->name('admin.courses.videos.store');
    Route::put('/admin/recorded-courses/videos/{video}', [AdminCourseController::class, 'updateVideo'])->name('admin.courses.videos.update');
    Route::delete('/admin/recorded-courses/videos/{video}', [AdminCourseController::class, 'destroyVideo'])->name('admin.courses.videos.destroy');
    Route::get('/admin/recorded-courses/videos/{video}', [AdminCourseController::class, 'showVideo'])->name('admin.courses.videos.show');

    Route::post('/admin/recorded-courses/videos/{video}/questions', [AdminCourseController::class, 'storeQuestion'])->name('admin.courses.questions.store');
    Route::put('/admin/recorded-courses/questions/{question}', [AdminCourseController::class, 'updateQuestion'])->name('admin.courses.questions.update');
    Route::delete('/admin/recorded-courses/questions/{question}', [AdminCourseController::class, 'destroyQuestion'])->name('admin.courses.questions.destroy');

    Route::get('/admin/live_class_batches/{board}/{grade}', [LiveClassBatchController::class, 'index'])->name('admin.live_class_batches.index');
    Route::post('/admin/live_class_batches/{board}/{grade}/store', [LiveClassBatchController::class, 'store'])->name('admin.live_class_batches.store');
    Route::get('/admin/live_class_batches/{board}/{grade}/{batch}', [LiveClassBatchController::class, 'show'])->name('admin.live_class_batches.show');
    Route::get('/admin/live_class_batches/{board}/{grade}/{batch}/edit', [LiveClassBatchController::class, 'edit'])->name('admin.live_class_batches.edit');
    Route::put('/admin/live_class_batches/{board}/{grade}/{batch}', [LiveClassBatchController::class, 'update'])->name('admin.live_class_batches.update');
    Route::delete('/admin/live_class_batches/{board}/{grade}/{batch}', [LiveClassBatchController::class, 'destroy'])->name('admin.live_class_batches.destroy');

    // CSV uploads: demo file, preview of the uploaded rows, then the actual import
    Route::prefix('/admin/live_class_batches/{board}/{grade}')->name('admin.csv.')->group(function () {
        Route::get('/csv/demo', [CsvImportController::class, 'batchDemo'])->name('batches.demo');
        Route::post('/csv/preview', [CsvImportController::class, 'batchPreview'])->name('batches.preview');
        Route::post('/csv/import', [CsvImportController::class, 'batchImport'])->name('batches.import');
        Route::get('/{batch}/csv/demo', [CsvImportController::class, 'classDemo'])->name('classes.demo');
        Route::post('/{batch}/csv/preview', [CsvImportController::class, 'classPreview'])->name('classes.preview');
        Route::post('/{batch}/csv/import', [CsvImportController::class, 'classImport'])->name('classes.import');
    });

    Route::get('/admin/live_class/{live_class}', [LiveClassController::class, 'show'])->name('admin.live_classes.index');
    Route::post('/admin/live_class/store', [LiveClassController::class, 'store'])->name('admin.live_classes.store');
    Route::put('/admin/live_class/{live_class}', [LiveClassController::class, 'update'])->name('admin.live_classes.update');
    Route::put('/admin/live_class/{live_class}/free', [LiveClassController::class, 'updateFree'])->name('admin.live_classes.free');
    Route::post('/admin/live_class/{live_class}/connect-batch', [LiveClassController::class, 'connectBatch'])->name('admin.live_classes.connect_batch');

    Route::get('/admin/meetings', [TeacherMeetingController::class, 'index'])->name('admin.meetings.index');
    Route::get('/admin/meetings/create', [TeacherMeetingController::class, 'create'])->name('admin.meetings.create');
    Route::get('/admin/meetings/start', [TeacherMeetingController::class, 'startForm'])->name('admin.meetings.start');
    Route::post('/admin/meetings/start', [TeacherMeetingController::class, 'start'])->name('admin.meetings.start.store');
    Route::post('/admin/meetings', [TeacherMeetingController::class, 'store'])->name('admin.meetings.store');
    Route::get('/admin/meetings/{meeting}/edit', [TeacherMeetingController::class, 'edit'])->name('admin.meetings.edit');
    Route::put('/admin/meetings/{meeting}', [TeacherMeetingController::class, 'update'])->name('admin.meetings.update');
    Route::patch('/admin/meetings/{meeting}/cancel', [TeacherMeetingController::class, 'cancel'])->name('admin.meetings.cancel');
    Route::get('/admin/meetings/{meeting}/join', [TeacherMeetingController::class, 'adminJoin'])->name('admin.meetings.join');
    Route::get('/admin/meetings/{meeting}/recordings', [TeacherMeetingController::class, 'recordings'])->name('admin.meetings.recordings');
    Route::get('/admin/meeting-recordings/{recording}/stream', [TeacherMeetingController::class, 'streamRecording'])->name('admin.meetings.recordings.stream');
    Route::delete('/admin/meeting-recordings/{recording}', [TeacherMeetingController::class, 'destroyRecording'])->name('admin.meetings.recordings.destroy');

    Route::get('/admin/jitsi/{liveClass}/join', [JitsiController::class, 'adminJoin'])->name('admin.jitsi.join');

    Route::get('admin/wallets', [WalletController::class, 'index'])->name('admin.wallet.index');
    Route::get('admin/wallet/top-up/requests', [WalletController::class, 'topup_requests'])->name('admin.top-up.requests');
    Route::get('admin/wallet/top-up/request/{id}', [WalletController::class, 'topup_request_details'])->name('admin.top-up.request.details');
    Route::get('admin/wallet/top-up/request/{id}/screenshot', [WalletController::class, 'topup_request_screenshot'])->name('admin.top-up.request.screenshot');
    Route::patch('admin/wallet/top-up-request/{id}/status', [WalletController::class, 'topup_request_update_status'])->name('admin.top-up.request.update-status');
    Route::get('admin/referrals', [ReferralController::class, 'index'])->name('admin.referrals.index');
    Route::put('admin/referrals', [ReferralController::class, 'update'])->name('admin.referrals.update');
    Route::patch('admin/referrals/{reward}/approve', [ReferralController::class, 'approve'])->name('admin.referrals.approve');
    Route::get('admin/vouchers', [WalletController::class, 'vouchers'])->name('admin.vouchers.index');
    Route::get('admin/voucher/{id}', [WalletController::class, 'voucher_show'])->name('admin.vouchers.show');
    Route::post('admin/voucher/store', [WalletController::class, 'voucher_store'])->name('admin.vouchers.store');

    Route::get('admin/demo', [AdminController::class, 'demo']);
    Route::post('/video/track', [AdminController::class, 'trackWatchTime'])->name('video.track');
});


// Lectures stored on the local server's private disk - access is checked
// per role inside the controller (admin / assigned teacher / student).
Route::middleware('auth')->get('/recorded-lectures/{video}/stream', [RecordedLectureController::class, 'stream'])
    ->name('recorded_lectures.stream');

// Recordings of live classes, for the class's teacher, admins and enrolled students.
Route::middleware('auth')->get('/class-recordings/{recording}/stream', [ClassRecordingController::class, 'stream'])
    ->name('class_recordings.stream');

// Videos and documents of a batch or a live class, for its teacher, admins and enrolled students.
Route::middleware('auth')->get('/batch-materials/{material}/file', [BatchMaterialController::class, 'file'])
    ->name('batch_materials.file');

// Teacher Routes
Route::middleware(['auth', 'role:teacher'])->group(function () {

    Route::get('/teacher/dashboard', [TeacherController::class, 'dashboard'])->name('teacher.dashboard');
    Route::get('/teacher/profile', [TeacherController::class, 'profile'])->name('teacher.profile');
    Route::get('/teacher/messages', [ChatController::class, 'teacherPage'])->name('teacher.messages');
    Route::get('/teacher/meetings', [TeacherController::class, 'meetings'])->name('teacher.meetings');
    Route::get('/teacher/meetings/{meeting}/join', [TeacherMeetingController::class, 'join'])->name('teacher.meetings.join');
    Route::get('/teacher/wallet', [TeacherController::class, 'wallet'])->name('teacher.wallet');
    Route::get('/teacher/simulators', [TeacherController::class, 'simulators'])->name('teacher.simulators');
    Route::get('/teacher/simulators/{any}', [TeacherController::class, 'simulators'])->where('any', '.*')->name('teacher.simulators.any');
    Route::get('/teacher/batches', [TeacherController::class, 'batches'])->name('teacher.batches');
    Route::get('/teacher/{board}/{grade}/batches', [TeacherController::class, 'live_class_batches_index'])->name('teacher.live_class_batches.index');
    Route::get('/teacher/live-class-batch/{id}', [TeacherController::class, 'live_class_batch_show'])->name('teacher.live_class_batch.show');
    Route::get('/teacher/live-class/{id}', [TeacherController::class, 'live_class_show'])->name('teacher.live_class.show');
    Route::get('/teacher/recorded-courses', [TeacherController::class, 'recorded_courses'])->name('teacher.recorded_courses');
    Route::get('/teacher/recorded-courses/{id}', [TeacherController::class, 'recorded_courses'])->name('teacher.recorded_courses.show');

    Route::get('/teacher/jitsi/{liveClass}/join', [JitsiController::class, 'teacherJoin'])->name('teacher.jitsi.join');
    
    Route::post('/mcq/store', [TeacherController::class, 'mcq_store'])->name('mcq.store');
});

// Student Routes
Route::middleware(['auth', 'role:student'])->group(function () {

    Route::post('student/logout', [LoginController::class, 'logout'])->name('student.logout');

    Route::get('/dashboard', [StudentController::class, 'dashboard'])->name('student.dashboard');

    // courses
    Route::get('/courses', [StudentController::class, 'courses'])->name('student.courses');
    Route::get('/course/{id}', [CourseController::class, 'index'])->name('course.index');
    Route::get('/video/{id}', [VideoController::class, 'index'])->name('video.index');

    // live classes
    Route::get('/live-classes', [StudentController::class, 'live_classes'])->name('student.live_classes');
    Route::get('/browse-live-classes', [StudentController::class, 'browse_live_classes'])->name('student.browse_live_classes');
    Route::get('/live-classes-batch/{id}', [StudentController::class, 'live_class_batch'])->name('student.live_class_batch');
    
    Route::get('/live-class/{id}/recording', [StudentController::class, 'live_class_recording'])->name('student.live_class.recording');

    Route::post('/live-class-enroll/{id}', [StudentController::class, 'live_class_enroll'])->name('student.live_class.enroll');
    Route::post('/live-class-batch-enroll/{id}', [StudentController::class, 'live_classes_batch_enroll'])->name('student.live_class_batch.enroll');

    // boards
    Route::get('/examination-boards', [StudentController::class, 'boards'])->name('student.boards');

    // subjects
    Route::get('/subjects', [StudentController::class, 'subjects'])->name('student.subjects');

    // simulators
    Route::get('/simulators', [StudentController::class, 'simulators'])->name('student.simulators');
    Route::get('/simulators/{any}', [StudentController::class, 'simulators'])->where('any', '.*')->name('student.simulators.any');

    // books
    Route::get('/books', [StudentController::class, 'books'])->name('student.books');

    // past papers
    Route::get('/past-papers', [StudentController::class, 'past_papers'])->name('student.past_papers');

    // teachers
    Route::get('/teachers', [StudentController::class, 'teachers'])->name('student.teachers');
    Route::get('/teacher/{id}', [StudentController::class, 'teacher'])->name('student.teacher');

    // profile
    Route::get('/profile', [StudentController::class, 'profile'])->name('student.profile');
    Route::post('/profile-update', [StudentController::class, 'profile_update'])->name('student.profile.update');

    // Messages are part of each batch now; old links land on the class list.
    Route::redirect('/messages', '/live-classes')->name('student.messages');

    // Wallet
    Route::get('/wallet', [StudentController::class, 'wallet'])->name('student.wallet');
    Route::get('/top-up', [StudentController::class, 'topup'])->name('student.topup');
    Route::get('/withdraw', [StudentController::class, 'withdraw'])->name('student.withdraw');

    Route::post('/meeting/join', [StudentController::class, 'join'])->name('student.meeting.join');

    Route::post('/jitsi/token', [JitsiController::class, 'token'])->name('student.jitsi.token');
    Route::post('/jitsi/session/claim', [JitsiController::class, 'claimSession'])->name('student.jitsi.session.claim');
    Route::post('/jitsi/session/heartbeat', [JitsiController::class, 'heartbeat'])->name('student.jitsi.session.heartbeat');
    Route::post('/jitsi/session/end', [JitsiController::class, 'endSession'])->name('student.jitsi.session.end');
});