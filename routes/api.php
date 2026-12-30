<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ApiController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\BatchMaterialController;
use App\Http\Controllers\ClassRecordingController;
use App\Http\Controllers\StudentLectureController;
use App\Http\Controllers\TeacherCourseController;
use App\Http\Controllers\TeacherHomeController;
use App\Http\Controllers\TeacherMeetingController;

Route::middleware(['web', 'auth'])->prefix('student')->group(function () {

    Route::get('/dashboard-data', [ApiController::class, 'student_dashboard_data'])->name('student.dashboard.data');

    Route::get('/profile-data', [ApiController::class, 'student_profile_data'])->name('student.profile.data');

    Route::get('/wallet-data', [ApiController::class, 'student_wallet_data'])->name('student.wallet.data');
    Route::get('/wallet-transactions', [ApiController::class, 'student_wallet_transactions'])->name('student.wallet.transactions');
    Route::post('/redeem-voucher', [ApiController::class, 'student_redeem_voucher'])->middleware('throttle:10,1')->name('student.redeem.voucher');
    Route::post('/topup-request', [ApiController::class, 'student_topup_request'])->name('student.topup.request');
    Route::post('/withdraw-request', [ApiController::class, 'student_withdraw_request'])->name('student.withdraw.request');

    Route::get('/subjects-data', [ApiController::class, 'student_subjects_data'])->name('student.subjects.data');

    Route::get('/teachers-data', [ApiController::class, 'student_teachers_data'])->name('student.teachers.data');
    Route::get('/teacher-profile-data/{id}', [ApiController::class, 'student_teacher_profile_data'])->name('student.teacher_profile.data');

    Route::get('/books-data', [ApiController::class, 'student_books_data'])->name('student.books.data');

    Route::get('/live-classes-data', [ApiController::class, 'student_live_classes_data'])->name('student.live_classes.data');
    Route::get('/browse-live-classes-data', [ApiController::class, 'browse_live_classes_data'])->name('student.browse_live_classes.data');
    Route::get('/live-class-batch/{id}', [ApiController::class, 'student_live_class_batch'])->name('student.live_class_batch');

    // Recorded lectures - pay as you watch (charged per 30 seconds).
    Route::get('/recorded-courses', [StudentLectureController::class, 'courses'])->name('student.recorded_courses.data');
    Route::get('/recorded-courses/{course}', [StudentLectureController::class, 'course'])->name('student.recorded_course.data');
    Route::get('/lectures/{video}', [StudentLectureController::class, 'lecture'])->name('student.lecture.data');
    Route::post('/lectures/{video}/start', [StudentLectureController::class, 'start'])->name('student.lecture.start');
    Route::post('/lecture-sessions/{session}/tick', [StudentLectureController::class, 'tick'])->name('student.lecture.tick');
    Route::post('/lecture-sessions/{session}/end', [StudentLectureController::class, 'end'])->name('student.lecture.end');
    Route::post('/lecture-questions/{question}/answer', [StudentLectureController::class, 'answer'])->name('student.lecture.answer');
});

Route::middleware(['web', 'auth'])->prefix('teacher')->group(function () {

    Route::get('/dashboard-data', [ApiController::class, 'teacher_dashboard_data'])->name('teacher.dashboard.data');

    Route::get('/overview', [TeacherHomeController::class, 'overview'])->name('teacher.overview');
    Route::get('/batches', [TeacherHomeController::class, 'batches'])->name('teacher.batches.data');
    Route::get('/meetings', [TeacherMeetingController::class, 'mine'])->name('teacher.meetings.data');
    Route::get('/profile-data', [ApiController::class, 'teacher_profile_data'])->name('teacher.profile.data');
    Route::get('/wallet-data', [ApiController::class, 'teacher_wallet_data'])->name('teacher.wallet.data');
    Route::post('/profile-update', [ApiController::class, 'teacher_profile_update'])->name('teacher.profile.update');

    Route::get('/live-class-batches-data/{board}/{grade}', [ApiController::class, 'teacher_live_class_batches_data'])->name('teacher.live_class_batches.data');
    Route::get('/live-class-batch-data/{id}', [ApiController::class, 'teacher_live_class_batch_data'])->name('teacher.live_class_batch.data');
    Route::get('/live-class-data/{id}', [ApiController::class, 'teacher_live_class_data'])->name('teacher.live_class.data');

    Route::post('/live-class-store', [ApiController::class, 'teacher_live_class_store'])->name('teacher.live_class.store');
    Route::put('/live-class-update/{live_class}', [ApiController::class, 'teacher_live_class_update'])->name('teacher.live_class.update');

    Route::get('/recorded-courses', [TeacherCourseController::class, 'index'])->name('teacher.recorded_courses.data');
    Route::post('/recorded-courses', [TeacherCourseController::class, 'store'])->name('teacher.recorded_courses.store');
    Route::get('/recorded-courses/{course}', [TeacherCourseController::class, 'show'])->name('teacher.recorded_courses.show.data');
    Route::post('/recorded-courses/{course}/videos', [TeacherCourseController::class, 'storeVideo'])->name('teacher.recorded_courses.videos.store');
    Route::delete('/recorded-courses/videos/{video}', [TeacherCourseController::class, 'destroyVideo'])->name('teacher.recorded_courses.videos.destroy');
    Route::post('/recorded-courses/videos/{video}/questions', [TeacherCourseController::class, 'storeQuestion'])->name('teacher.recorded_courses.questions.store');
    Route::delete('/recorded-courses/questions/{question}', [TeacherCourseController::class, 'destroyQuestion'])->name('teacher.recorded_courses.questions.destroy');
});

// Student/teacher chat. Both sides use the same endpoints; ChatController
// works out what each person may see from their role.
Route::middleware(['web', 'auth'])->prefix('chat')->group(function () {
    Route::get('/conversations', [ChatController::class, 'index'])->name('chat.index');
    Route::post('/conversations', [ChatController::class, 'open'])->middleware('throttle:30,1,chat-open')->name('chat.open');
    Route::get('/conversations/{conversation}/messages', [ChatController::class, 'messages'])->name('chat.messages');
    Route::post('/conversations/{conversation}/messages', [ChatController::class, 'send'])->middleware('throttle:20,1,chat-send')->name('chat.send');
    Route::delete('/messages/{message}', [ChatController::class, 'destroy'])->name('chat.messages.destroy');
    Route::get('/unread', [ChatController::class, 'unread'])->name('chat.unread');
});

// Class recordings. One set of endpoints for the admin, the class's teacher
// and its students; ClassRecordingService decides who may do what.
Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/live-classes/{liveClass}/recordings', [ClassRecordingController::class, 'index'])->name('class_recordings.index');
    Route::post('/live-classes/{liveClass}/recordings', [ClassRecordingController::class, 'start'])->name('class_recordings.start');
    Route::post('/class-recordings/{recording}/chunk', [ClassRecordingController::class, 'chunk'])->name('class_recordings.chunk');
    Route::delete('/class-recordings/{recording}', [ClassRecordingController::class, 'destroy'])->name('class_recordings.destroy');
});

// Videos and documents of a batch or of one live class, the same way; BatchMaterialService decides.
Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/batches/{batch}/materials', [BatchMaterialController::class, 'index'])->name('batch_materials.index');
    Route::post('/batches/{batch}/materials', [BatchMaterialController::class, 'start'])->name('batch_materials.start');
    Route::get('/live-classes/{liveClass}/materials', [BatchMaterialController::class, 'classIndex'])->name('class_materials.index');
    Route::post('/live-classes/{liveClass}/materials', [BatchMaterialController::class, 'classStart'])->name('class_materials.start');
    Route::post('/batch-materials/{material}/chunk', [BatchMaterialController::class, 'chunk'])->name('batch_materials.chunk');
    Route::delete('/batch-materials/{material}', [BatchMaterialController::class, 'destroy'])->name('batch_materials.destroy');
});

// Shared between students and teachers - identical content either way,
// so this isn't duplicated under both /student and /teacher prefixes.
Route::middleware(['web', 'auth'])->prefix('simulators')->group(function () {
    Route::get('/subjects', [ApiController::class, 'simulator_subjects_data'])->name('simulators.subjects.data');
    Route::get('/by-subject/{subject}', [ApiController::class, 'simulators_by_subject_data'])->name('simulators.by_subject.data');
});