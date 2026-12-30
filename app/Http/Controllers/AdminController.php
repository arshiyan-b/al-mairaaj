<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use App\Mail\TeacherPasswordReset;
use App\Models\AllowedClass;
use App\Models\CurriculumSubject;
use App\Models\Role;
use App\Models\User;
use App\Models\BatchEnrollment;
use App\Models\Teacher;
use App\Models\TeacherApplication;
use App\Models\TeacherDoc;
use App\Models\TeacherProfile;
use App\Models\Student;
use App\Models\Grade;
use App\Models\Subject;
use App\Models\Course;
use App\Models\TopupRequest;

class AdminController extends Controller
{
    protected $grades;
    protected $subjects;
    public function __construct()
    {
        $this->middleware(function ($request, $next) {

            $this->grades = Grade::with('board')->get();
            $this->subjects = Subject::all();

            return $next($request);
        });
    }
    private function token(): string
    {
        return Cache::remember('google_access_token', 3500, function () {
            $creds = config('services.google');

            $response = Http::asForm()
                ->withOptions(['curl' => [CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4]])
                ->post('https://oauth2.googleapis.com/token', [
                    'client_id' => $creds['client_id'],
                    'client_secret' => $creds['client_secret'],
                    'refresh_token' => $creds['refresh_token'],
                    'grant_type' => 'refresh_token',
                ]);

            $response->throw();

            return $response->json()['access_token'];
        });
    }

    public function dashboard()
    {
        return view('admin.dashboard', [
            'studentCount' => Student::count(),
            'newStudentCount' => Student::where('created_at', '>=', now()->subDays(7))->count(),
            'referredCount' => Student::whereNotNull('referred_by_id')->count(),
            'recentStudents' => Student::latest('id')->take(6)->get(),
            'teacherCount' => Teacher::count(),
            'courseCount' => Course::count(),
            'publishedCourseCount' => Course::where('status', 'published')->count(),
            'pendingApplicationCount' => TeacherApplication::where('status', 'pending')->count(),
            'pendingTopupCount' => TopupRequest::where('status', 'pending')->count(),
        ]);
    }

    public function student()
    {
        $studentList = Student::with('referrer')
            ->withCount(['referrals' => fn ($query) => $query->where('otp_verified', 1)])
            ->latest('id')
            ->get();

        return view('admin.student', compact('studentList'));
    }

    public function teacher_applications()
    {
        $teacherApplications = TeacherApplication::all();
        return view('admin.teacher.application.index', compact('teacherApplications'));
    }
    public function teacher_application_show($id)
    {
        $application = TeacherApplication::find($id);
        $docs = TeacherDoc::where('application_id', $id)->get();
        return view('admin.teacher.application.show', compact('application', 'docs'));
    }
    public function teacher_application_update_status(Request $request, $id)
    {
        $application = TeacherApplication::find($id);
        $request->validate([
            'status' => 'required|in:pending,approved,rejected',
        ]);

        $application->update([
            'status' => $request->status,
        ]);

        if ($request->status === 'approved') {

            $teacher = Teacher::where('application_id', $application->id)->first();

            if (!$teacher) {
                $teacher = Teacher::create([
                    'application_id' => $application->id,
                    'name' => $application->name,
                ]);
            } else {
                $teacher->update([
                    'status' => 'active',
                ]);
            }

            $this->syncTeacherProfile($teacher, $application);
        }

        return redirect()
            ->back()
            ->with('success', 'Teacher status updated successfully.');
    }

    /**
     * Copy the approved application's (and its docs') data into a
     * TeacherProfile row, creating it the first time a teacher is approved
     * and refreshing it on every subsequent approval. This becomes the
     * teacher's own editable profile going forward.
     */
    private function syncTeacherProfile(Teacher $teacher, TeacherApplication $application): void
    {
        $resume = $application->teacherDocs()->where('type', 'resume')->value('file_path');
        $picture = $application->teacherDocs()->where('type', 'picture')->value('file_path');

        TeacherProfile::updateOrCreate(
            ['teacher_id' => $teacher->id],
            [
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
            ]
        );
    }

    public function teacher()
    {
        $teachers = Teacher::with(['profile', 'user:id,email'])->withCount('batches')->orderBy('name')->get();
        return view('admin.teacher.index', compact('teachers'));
    }
    public function teacher_show($id)
    {
        $teacher = Teacher::with('application', 'profile')->findOrFail($id);

        if (!$teacher->profile) {
            $this->syncTeacherProfile($teacher, $teacher->application);
            $teacher->load('profile');
        }

        $batches = $teacher->batches()->with('curriculumSubjects')->withCount(['liveClasses', 'enrollments'])->orderByDesc('start_date')->get();
        $classes = AllowedClass::where('teacher_id', $id)->get();
        $curriculumSubjects = CurriculumSubject::all()->keyBy('id');

        return view('admin.teacher.details', [
            'teacher' => $teacher,
            'profile' => $teacher->profile,
            'classes' => $classes,
            'batches' => $batches,
            'studentCount' => BatchEnrollment::whereIn('batch_id', $batches->modelKeys())->distinct()->count('student_id'),
            'courseCount' => $teacher->courses()->count(),
            'grades' => $this->grades,
            'subjects' => $this->subjects,
            'curriculumSubjects' => $curriculumSubjects,
        ]);
    }

    /** Show or hide a teacher; an inactive one can't log in either. */
    public function teacher_update_active(Request $request, Teacher $teacher)
    {
        $request->validate(['is_active' => 'required|boolean']);
        $teacher->update(['is_active' => $request->boolean('is_active')]);

        return back()->with('success', $teacher->is_active
            ? "{$teacher->name} is active: students can see them, and they can log in."
            : "{$teacher->name} is inactive: hidden from students, and unable to log in.");
    }
    public function teacher_update(Request $request, Teacher $teacher)
    {
        $profile = $teacher->profile;

        abort_unless($profile, 404);

        $validated = $request->validate([
            'name' => 'required|string|max:50',
            'cnic' => 'required|string|max:15|unique:teacher_profiles,cnic,' . $profile->id,
            'gender' => 'required|in:male,female,other',
            'phone_number' => 'required|string|max:15',
            'whatsapp_number' => 'required|string|max:15',
            'email' => ['required', 'email', 'max:60', 'unique:teacher_profiles,email,' . $profile->id, $teacher->freeEmailRule()],
            'city' => 'required|string|max:50',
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

        // The Teacher record keeps its own copy of the name, so update both.
        $teacher->update(['name' => $validated['name']]);

        if ($request->hasFile('resume')) {
            $this->replaceTeacherProfileFile($profile, 'resume', $request->file('resume'), 'teacher_docs/resumes');
        }

        if ($request->hasFile('picture')) {
            $this->replaceTeacherProfileFile($profile, 'picture', $request->file('picture'), 'teacher_docs/pictures');
        }

        $profile->save();

        return redirect()
            ->route('admin.teachers.show', $teacher->id)
            ->with('success', 'Teacher details updated successfully.');
    }

    private function replaceTeacherProfileFile(TeacherProfile $profile, string $column, $file, string $directory): void
    {
        if ($profile->{$column}) {
            Storage::disk('public')->delete($profile->{$column});
        }

        $profile->{$column} = $file->store($directory, 'public');
    }

    public function teacher_assign_subjects(Request $request, Teacher $teacher)
    {
        $request->validate([
            'teacherGrades' => 'required|exists:grades,id',

            'teacherSubjects' => 'required|array|min:1',
            'teacherSubjects.*' => 'exists:curriculum_subjects,id',
        ]);

        $teacher = Teacher::findOrFail($request->teacher_id);

        $grade = Grade::with('board')->findOrFail($request->teacherGrades);

        $subjectIds = collect($request->teacherSubjects)
            ->unique()
            ->values()
            ->toArray();

        // Check if a row already exists for this teacher + grade
        $allowedClass = AllowedClass::where('teacher_id', $teacher->id)
            ->where('grade_id', $grade->id)
            ->first();

        if ($allowedClass) {

            // Merge subject ids into the existing row
            $existingSubjectIds = collect($allowedClass->curriculum_subject_ids ?? []);

            $allowedClass->update([
                'curriculum_subject_ids' => $existingSubjectIds
                    ->merge($subjectIds)
                    ->unique()
                    ->values()
                    ->toArray(),
            ]);

        } else {

            // Create a new row for this grade
            AllowedClass::create([
                'teacher_id'              => $teacher->id,
                'grade_id'                => $grade->id,
                'curriculum_subject_ids'  => $subjectIds,
            ]);
        }

        return back()->with('success', 'Classes assigned successfully.');
    }
    public function teacher_class_destroy($id)
    {
        $class = AllowedClass::find($id);
        $class->delete();

        return redirect()->back()->with('success', 'Class deleted successfully.');
    }

    public function teacher_create_user(Request $request, $id)
    {
        $teacher = Teacher::findOrFail($id);

        // They log in with the email on their profile, whatever was sent.
        $email = $teacher->profile?->email ?: $request->email;

        $validator = validator(['email' => $email] + $request->all(), [
            'email' => ['required', 'email', 'max:255', function ($attribute, $value, $fail) use ($teacher) {
                if ($teacher->emailTaken((string) $value)) {
                    $fail('Another account already uses that email.');
                }
            }],
            'password' => 'required|string|min:8',
        ]);

        if ($teacher->user_id || $validator->fails()) {
            return back()->with('error', $validator->errors()->first() ?: "{$teacher->name} already has a login.");
        }

        $teacherRole = Role::where('slug', 'teacher')->firstOrFail();

        $user = new User();
        $user->name = $teacher->name;
        $user->email = $email;
        $user->password = Hash::make($request->password);
        $user->role_id = $teacherRole->id;
        $user->save();

        $teacher->user_created = true;
        $teacher->user_id = $user->id;
        $teacher->save();

        return redirect()->back()->with('success', 'User created successfully!');
    }
    public function teacher_reset_passport(Request $request, $id)
    {
        $request->validate([
            'password' => [
                'required','string','min:8','confirmed',
            ],
            'email_teacher' => 'nullable|boolean',
        ]);

        $teacher = Teacher::findOrFail($id);

        $user = $teacher->user;

        if (!$user) {
            return redirect()
                ->back()
                ->with('error', 'No user account is associated with this teacher.');
        }

        $user->update([
            'password' => Hash::make($request->password),
        ]);

        if (! $request->boolean('email_teacher')) {
            return back()->with('success', 'Teacher password reset successfully.');
        }

        // Sent right away, not later, so the admin knows whether it worked.
        $address = $teacher->contactEmail();
        $sent = rescue(function () use ($address, $teacher, $user, $request) {
            Mail::to($address)->send(new TeacherPasswordReset($teacher->name, $user->email, $request->password));

            return true;
        }, false);

        return $sent
            ? back()->with('success', "Password reset and emailed to {$address}.")
            : back()->with('error', "The password was reset, but the email to {$address} could not be sent. Give {$teacher->name} the new password yourself.");
    }
    public function teacher_user(Request $request)
    {
        $validated = $request->validate([
            'teacherEmail' => 'required|string|max:255',
            'teacherPassword' => 'required|string|max:15',
            'teacher_id' => 'required|exists:teachers,teacher_id',
        ]);

        $teacher = Teacher::findOrFail($request->teacher_id);

        $teacher->user_created = true;

        $teacher->save();

        $user = new User();
        $user->name = $teacher->teacher_name;
        $user->email = $validated['teacherEmail'];
        $user->password = Hash::make($validated['teacherPassword']);
        $user->role = 'teacher';
        $user->teacher_id = $teacher->teacher_id;

        $user->save();

        return redirect()->back()->with('success', 'Teacher added successfully!');
    }

     public function books_index($board)
    {

        dd($board);
        return view('admin.books.index', compact('board'));
    }

    public function demo()
    {
        $videoId = 123;
        return view('admin.demo', compact('videoId'));
    }

    public function trackWatchTime(Request $request)
    {
        $data = $request->validate([
            'video_id' => 'required|string',
            'user_id' => 'required|integer|exists:users,id',
            'watch_time' => 'required|numeric|min:0|max:15',
            'is_completed' => 'sometimes|boolean'
        ]);

        // For now, just dump the data - you'll want to store this in your database
        dd($data);

        // Later implementation might look like:
        // VideoView::create($data);
        // return response()->json(['success' => true]);
    }
}