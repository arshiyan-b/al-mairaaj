<?php

namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

use App\Models\Role;
use App\Models\Student;
use App\Models\StudentUserOtp;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherApplication;
use App\Models\TeacherDoc;
use App\Models\User;
use App\Models\Grade;
use App\Models\StudentWallet;

use App\Services\EmailCodeService;
use App\Services\ReferralService;
use App\Services\TeacherResetCodeService;

class LoginController extends Controller
{
    private const PASSWORD_RULE = 'regex:/^(?=.*[A-Z])(?=.*[a-z])(?=.*\d)(?=.*[@$!%*?&])[A-Za-z\d@$!%*?&]{8,}$/';
    private const PASSWORD_MESSAGE = 'Password must be at least 8 characters long and include: one uppercase letter, one lowercase letter, one number, and one special character.';

    public function __construct(
        private EmailCodeService $codes,
        private TeacherResetCodeService $teacherCodes,
        private ReferralService $referrals,
    ) {}

    // Show login form
    public function showLoginForm()
    {
        return view('login'); // Return the login view
    }

    public function teacher_register(Request $request)
    {
        $grades = Grade::all();
        $subjects = Subject::all();

        return view('register_as_a_teacher', compact('grades', 'subjects'));
    }

    public function teacher_register_store (Request $request)
    {
        $request->validate([
            'teacher_name' => 'required|string|max:50',
            'teacher_cnic' => 'required|string|max:15|unique:teacher_applications,cnic',
            'teacher_gender' => 'required|in:male,female,other',
            'teacher_phone_no' => 'required|string|max:15',
            'teacher_whatsapp_no' => 'required|string|max:15',
            'teacher_email' => 'required|email|max:60|unique:teacher_applications,email',
            'teacher_city' => 'required|string|max:50',
            'teacher_address' => 'required|string|max:120',
            'highest_degree' => 'required|string|max:45',
            'field_of_study' => 'required|string|max:65',
            'university' => 'required|string|max:75',
            'experience' => 'required',

            'preferred_grades' => 'required|array|min:1',
            'preferred_grades.*' => 'integer|exists:grades,id',

            'preferred_subjects' => 'required|array|min:1',
            'preferred_subjects.*' => 'string|max:255',

            'preferred_timings' => 'required|array|min:1',
            'preferred_timings.*' => 'required|string|in:Morning,Afternoon,Evening,Night',

            // Picture is presented as optional on the form, so the validation
            // now matches that instead of silently rejecting valid submissions.
            'resume' => 'required|file|mimes:pdf,doc,docx|max:5120',
            'picture' => 'nullable|image|max:3072',
            'agree' => 'accepted',
        ], [
            'teacher_cnic.unique' => 'That CNIC is already registered with us.',
            'teacher_email.unique' => 'That email is already registered with us.',
            'resume.max' => 'Your resume is a bit large — please keep it under 5MB.',
            'picture.max' => 'Your picture is a bit large — please keep it under 3MB.',
            'agree.accepted' => 'Please accept the terms to continue.',
        ]);

        // Everything past this point is no longer covered by the validation
        // above, so wrap it and make sure a failure here (a bad upload, a
        // database hiccup, etc.) still tells the applicant what happened
        // instead of leaving them looking at a blank error page.
        try {

            DB::transaction(function () use ($request) {

                $teacherApplication = TeacherApplication::create([
                    'name' => $request->teacher_name,
                    'cnic' => $request->teacher_cnic,
                    'gender' => $request->teacher_gender,
                    'phone_number' => $request->teacher_phone_no,
                    'whatsapp_number' => $request->teacher_whatsapp_no,
                    'email' => $request->teacher_email,
                    'city' => $request->teacher_city,
                    'address' => $request->teacher_address,
                    'highest_degree' => $request->highest_degree,
                    'field_of_study' => $request->field_of_study,
                    'university' => $request->university,
                    'experience' => $request->experience,
                    'preferred_grades' => $request->preferred_grades,
                    'preferred_subjects' => $request->preferred_subjects,
                    'preferred_timings' => $request->preferred_timings,
                    'agree' => 'yes',
                    'user_created' => 0,
                ]);

                if ($request->hasFile('resume')) {
                    $path = $request->file('resume')->store('teacher_docs/resumes', 'public');

                    TeacherDoc::create([
                        'application_id' => $teacherApplication->id,
                        'type' => 'resume',
                        'file_path' => $path,
                    ]);
                }

                if ($request->hasFile('picture')) {
                    $path = $request->file('picture')->store('teacher_docs/pictures', 'public');

                    TeacherDoc::create([
                        'application_id' => $teacherApplication->id,
                        'type' => 'picture',
                        'file_path' => $path,
                    ]);
                }

            });

        } catch (\Throwable $e) {

            Log::error('Teacher application submission failed: ' . $e->getMessage());

            return redirect()
                ->back()
                ->withInput()
                ->with('error', "We hit a snag saving your application and it wasn't submitted. Please try again, and if it keeps happening, reach out to us directly so we can help.");
        }

        return redirect()
            ->back()
            ->with('success', "Thank you, {$request->teacher_name}! Your application is in good hands - our academic team will review it and reach out soon.");
    }

    public function register()
    {
        return view('register');
    }

    public function register_authenticate(Request $request, ReferralService $referrals)
    {
        $request->validate([
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'father_name' => 'required|string|max:255',
            'email' => 'required|email|unique:students,email|unique:users,email',
            'phone' => ['required', 'regex:/^\+[1-9]\d{7,14}$/'],
            'whatsapp' => ['required', 'regex:/^\+[1-9]\d{7,14}$/'],
            'password' => ['required', 'confirmed', self::PASSWORD_RULE],
            'referral_code' => ['nullable', 'string', 'max:30', function ($attribute, $value, $fail) use ($referrals) {
                if (! $referrals->isValid($value)) {
                    $fail('We could not find that referral code. Please check it, or leave the field empty.');
                } elseif ($referrals->isUsedUp($value)) {
                    $fail('This referral code has already been used. Please enter another code, or leave the field empty.');
                }
            }],
        ], [
            'email.unique' => 'This email is already registered.',
            'phone.regex' => 'Please enter a valid phone number including the country code.',
            'whatsapp.regex' => 'Please enter a valid phone number including the country code.',
            'password.confirmed' => 'Password confirmation does not match.',
            'password.regex' => self::PASSWORD_MESSAGE,
        ]);

        $student = Student::create([
            'first_name' => $request->first_name,
            'last_name' => $request->last_name,
            'father_name' => $request->father_name,
            'email' => $request->email,
            'phone_number' => $request->phone,
            'whatsapp_number' => $request->whatsapp,
            'referral_code_used' => ReferralService::normalize($request->referral_code) ?: null,
            'referred_by_id' => $referrals->findReferrer($request->referral_code)?->id,
        ]);

        $this->codes->send($student, EmailCodeService::REGISTRATION, Hash::make($request->password));

        return response()->json([
            'status' => 'success',
            'message' => 'OTP has been sent to your email address.',
            'redirect' => route('otp'),
            'email' => $student->email,
        ]);
    }
    public function verify_otp(Request $request)
    {
        $email = $request->input('email') ?? $request->query('email');

        if ($email) {
            return view('otp', compact('email'));
        } else {
            return redirect()->route('register')
                ->with('error', 'Email not found. Please start registration again.');
        }
    }

    public function verify_otp_authenticate(Request $request)
    {
        $request->validate(['email' => 'required|email', 'otp' => 'required|digits:6']);

        $record = $this->codes->latest($request->email, EmailCodeService::REGISTRATION);
        $result = $this->codes->check($record, $request->otp);

        if ($result === 'used') {
            return response()->json(['status' => 'success', 'message' => 'Your email is already confirmed.', 'redirect' => route('login')]);
        }

        $student = Student::where('email', $request->email)->first();
        if ($result !== 'ok' || ! $student) {
            return $this->codeProblem($student ? $result : 'none', $student ? fn () => $this->codes->send($student, EmailCodeService::REGISTRATION) : null);
        }

        $this->completeRegistrationOtp($record, $student, Role::where('slug', 'student')->firstOrFail());

        return response()->json([
            'status' => 'success',
            'message' => 'Your email is confirmed. You can log in now.',
            'redirect' => route('login'),
        ]);
    }

    /** "Send the code again" on the code pages. */
    public function resend_code(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email',
            'type' => 'required|in:'.EmailCodeService::REGISTRATION.','.EmailCodeService::RESET,
        ]);
        $teacher = $data['type'] === EmailCodeService::RESET ? $this->teacherResetting($data['email']) : null;
        $student = $teacher ? null : Student::where('email', $data['email'])->first();
        if (! $teacher && ! $student) {
            throw ValidationException::withMessages(['email' => 'No account found with that email.']);
        }

        if ($data['type'] === EmailCodeService::REGISTRATION && $student->otp_verified) {
            return response()->json(['status' => 'success', 'message' => 'Your email is already confirmed.', 'redirect' => route('login')]);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'We have sent the code again. Please check your inbox and spam folder.',
            'wait' => $teacher ? $this->teacherCodes->send($teacher, $data['email']) : $this->codes->send($student, $data['type']),
        ]);
    }

    /** $resend emails a new code and returns the seconds until another can be sent. */
    private function codeProblem(string $result, ?callable $resend)
    {
        // Too old or guessed too often: send a fresh one without being asked.
        if (in_array($result, ['expired', 'locked'], true) && $resend) {
            $wait = $resend();

            return response()->json([
                'status' => 'error',
                'message' => $result === 'expired'
                    ? 'That code has expired. We have emailed you a new one.'
                    : 'That code was entered wrongly too many times. We have emailed you a new one.',
                'wait' => $wait,
            ], 422);
        }

        return response()->json([
            'status' => 'error',
            'message' => [
                'wrong' => "That code isn't right. Please check the email and try again.",
                'used' => 'That code has already been used. Please ask for a new one.',
            ][$result] ?? 'We could not find a code for this email. Please ask for a new one.',
        ], 422);
    }


    /**
     * Shared by the manual OTP form and the one-click email link: marks the
     * OTP verified, creates the login-capable user account, links it back
     * to the student, and opens their wallet.
     */
    private function completeRegistrationOtp(StudentUserOtp $otpRecord, Student $student, Role $studentRole, ?string $password = null): User
    {
        $otpRecord->update([
            'status' => 'verified',
        ]);

        $student->update([
            'otp_verified' => 1,
        ]);

        $user = User::create([
            'name' => $student->full_name,
            'email' => $student->email,
            'password' => $password ?? $otpRecord->password,
            'role_id' => $studentRole->id,
            'student_id' => $student->id,
            'created_at' => now(),
            'email_verified_at' => now(),
        ]);

        $student->update([
            'user_id' => $user->id,
        ]);

        StudentWallet::create([
            'student_id' => $student->id,
            'balance' => 0,
            'currency' => 'PKR',
            'status' => 'active',
        ]);

        $this->referrals->friendJoined($student);

        return $user;
    }

    /**
     * The destination of the OTP email's "Verify Now" button. Requires a
     * valid Laravel signed-URL signature (added by the `signed` route
     * middleware) so the link can't be guessed or tampered with, and it
     * naturally stops working once the underlying OTP expires (10 minutes
     * after it was issued) since the signature is scoped to that same
     * expiry.
     */
    public function verify_otp_link(Request $request, StudentUserOtp $studentUserOtp)
    {
        // A link of ours that is only too old gets a helpful page, not an error.
        abort_unless(URL::hasCorrectSignature($request), 403);

        if ($studentUserOtp->type !== 'registration') {
            abort(404);
        }

        if ($studentUserOtp->status === 'verified') {
            return redirect()->route('login')
                ->with('success', 'Your email is already verified. Please log in.');
        }

        if ($studentUserOtp->status === 'expired' || $studentUserOtp->isExpired() || ! URL::signatureHasNotExpired($request)) {
            return redirect()->route('otp', ['email' => $studentUserOtp->email])
                ->with('error', 'That link has expired. Enter the code from our latest email, or ask for a new one.');
        }

        $student = Student::where('email', $studentUserOtp->email)->first();

        if (!$student) {
            return redirect()->route('register')
                ->with('error', 'We could not find your registration. Please sign up again.');
        }

        $studentRole = Role::where('slug', 'student')->first();

        if (!$studentRole) {
            return redirect()->route('otp', ['email' => $studentUserOtp->email])
                ->with('error', 'Something went wrong on our end. Please try again shortly.');
        }

        $this->completeRegistrationOtp($studentUserOtp, $student, $studentRole);

        return redirect()->route('login')
            ->with('success', 'Your email has been verified! You can now log in.');
    }

    public function authenticate(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        $student = Student::where('email', $request->email)->first();

        if ($student && !$student->otp_verified) {
            $pending = $this->codes->latest($student->email, EmailCodeService::REGISTRATION);

            // Otherwise anyone could swap in their own password before the
            // owner of this address confirms it.
            if ($pending?->password && ! Hash::check($request->password, $pending->password)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Invalid email or password.',
                ], 401);
            }

            $this->codes->send($student, EmailCodeService::REGISTRATION, $pending?->password ? null : Hash::make($request->password));

            return response()->json([
                'status' => 'success',
                'message' => 'OTP has been sent to your email address.',
                'redirect' => route('otp', ['email' => $student->email]),
                'email' => $student->email,
            ]);
        }

        if (Auth::attempt($request->only('email', 'password'))) {
            $request->session()->regenerate();

            $user = Auth::user();

            if ($user->role?->slug === 'teacher' && $user->teacher && ! $user->teacher->isActive()) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return response()->json([
                    'status' => 'error',
                    'message' => 'Your account is inactive. Please contact the academy.',
                ], 403);
            }

            if ($user->role->slug === 'student') {
                // Enforce a single active session per student: deleting every
                // other session row for this user invalidates them - the
                // next request on those other devices/tabs will find no
                // matching session and be treated as logged out.
                DB::table('sessions')
                    ->where('user_id', $user->id)
                    ->where('id', '!=', $request->session()->getId())
                    ->delete();

                return response()->json([
                    'status' => 'success',
                    'redirect' => route('student.dashboard'),
                ]);
            } elseif ($user->role->slug === 'admin') {
                return response()->json([
                    'status' => 'success',
                    'redirect' => route('admin.dashboard'),
                ]);
            } elseif ($user->role->slug === 'teacher') {
                return response()->json([
                    'status' => 'success',
                    'redirect' => route('teacher.dashboard'),
                ]);
            }

            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized role.',
            ], 403);
        }

        return response()->json([
            'status' => 'error',
            'message' => 'Invalid email or password.',
        ], 401);
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('login');
    }

    public function forgot_password()
    {
        return view('forgot_password');
    }

    public function reset_password()
    {
        return view('reset_password');
    }

    public function send_forgot_password_otp(Request $request)
    {
        $request->validate(['email' => 'required|email']);

        if ($teacher = $this->teacherResetting($request->email)) {
            $this->teacherCodes->send($teacher, $request->email);
        } elseif ($student = Student::where('email', $request->email)->first()) {
            $this->codes->send($student, EmailCodeService::RESET);
        } else {
            throw ValidationException::withMessages(['email' => 'No account found with that email.']);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'We have emailed you a code.',
            'redirect' => route('reset.password', ['email' => $request->email]),
            'email' => $request->email,
        ]);
    }

    /** The teacher whose password this email resets, or null if it is a student's or nobody's. */
    private function teacherResetting(string $email): ?Teacher
    {
        $teacher = $this->teacherCodes->findByLogin($email)
            ?? (Student::where('email', $email)->exists() ? null : $this->teacherCodes->findByProfile($email));

        if ($teacher && ! $teacher->isActive()) {
            throw ValidationException::withMessages(['email' => 'Your account is inactive. Please contact the academy.']);
        }

        return $teacher;
    }

    public function verify_reset_password_otp(Request $request)
    {
        $request->validate(['email' => 'required|email', 'otp' => 'required|digits:6']);

        if ($teacher = $this->teacherResetting($request->email)) {
            $result = $this->teacherCodes->check($teacher, $request->email, $request->otp);
            if ($result !== 'ok') {
                return $this->codeProblem($result, fn () => $this->teacherCodes->send($teacher, $request->email));
            }

            return $this->allowNewPassword($request, ['teacher_id' => $teacher->id], $teacher->user->email);
        }

        $student = Student::where('email', $request->email)->first();
        $record = $this->codes->latest($request->email, EmailCodeService::RESET);
        $result = $student ? $this->codes->check($record, $request->otp) : 'none';

        if ($result !== 'ok') {
            return $this->codeProblem($result, $student ? fn () => $this->codes->send($student, EmailCodeService::RESET) : null);
        }

        $record->update(['status' => 'verified']);

        return $this->allowNewPassword($request, ['student_id' => $student->id, 'record_id' => $record->id], $student->email);
    }

    /** Only this browser may now set the password, and only for a while. */
    private function allowNewPassword(Request $request, array $account, string $loginEmail)
    {
        $request->session()->put('password_reset', $account + ['until' => now()->addMinutes(15)->timestamp]);

        return response()->json([
            'status' => 'success',
            'message' => 'Code accepted. Choose your new password.',
            'email' => $loginEmail,
        ]);
    }

    public function update_reset_password(Request $request)
    {
        $request->validate([
            'password' => ['required', 'string', 'confirmed', self::PASSWORD_RULE],
        ], [
            'password.confirmed' => 'Password confirmation does not match.',
            'password.regex' => self::PASSWORD_MESSAGE,
        ]);

        // The account comes from the code that was checked, never from the request.
        $allowed = $request->session()->get('password_reset');
        $valid = $allowed && $allowed['until'] > now()->timestamp;
        $student = $valid && isset($allowed['student_id']) ? Student::find($allowed['student_id']) : null;
        $teacher = $valid && isset($allowed['teacher_id']) ? Teacher::find($allowed['teacher_id']) : null;

        if (! $student && ! $teacher?->user) {
            return response()->json([
                'status' => 'error',
                'message' => 'Please confirm the code from your email first.',
                'restart' => true,
            ], 403);
        }

        $hash = Hash::make($request->password);
        $user = $teacher?->user ?? User::find($student->user_id);

        if ($user) {
            $user->password = $hash;
            $user->save();
            DB::table('sessions')->where('user_id', $user->id)->delete();
        } else {
            // Never finished registering; the code just proved the address is theirs.
            $this->completeRegistrationOtp(StudentUserOtp::findOrFail($allowed['record_id']), $student, Role::where('slug', 'student')->firstOrFail(), $hash);
        }
        $request->session()->forget('password_reset');

        return response()->json([
            'status' => 'success',
            'message' => 'Your password has been changed.',
            'redirect' => route('login'),
        ]);
    }
    
}