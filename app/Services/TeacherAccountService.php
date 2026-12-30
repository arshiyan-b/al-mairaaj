<?php

namespace App\Services;

use App\Mail\AcademyMessage;
use App\Models\Role;
use App\Models\Teacher;
use App\Models\TeacherApplication;
use App\Models\TeacherProfile;
use App\Models\User;
use App\Support\MailLater;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** Turns an approved application into a teacher who can log in. */
class TeacherAccountService
{
    public function approve(TeacherApplication $application): Teacher
    {
        $teacher = Teacher::where('application_id', $application->id)->first();

        if ($teacher) {
            $teacher->update(['status' => 'active']);
        } else {
            $teacher = Teacher::create(['application_id' => $application->id, 'name' => $application->name]);
        }
        $this->syncProfile($teacher, $application);

        return $teacher->refresh();
    }

    /** Why this teacher can't be given a login, or null if nothing is in the way. */
    public function loginProblem(Teacher $teacher): ?string
    {
        $email = $teacher->profile?->email ?: $teacher->application?->email;

        return match (true) {
            ! $email => 'There is no email on their profile.',
            $teacher->emailTaken($email) => "Another account already uses {$email}.",
            default => null,
        };
    }

    /**
     * Gives the teacher a login with their profile's email. Nobody knows the
     * password: the email they get tells them how to choose their own.
     * Returns the problem, or null if it worked.
     */
    public function createLogin(Teacher $teacher): ?string
    {
        if ($teacher->user_id) {
            return null;
        }
        if ($problem = $this->loginProblem($teacher)) {
            return $problem;
        }

        DB::transaction(function () use ($teacher) {
            $email = $teacher->profile?->email ?: $teacher->application->email;
            $user = User::create([
                'name' => $teacher->name,
                'email' => $email,
                'password' => Hash::make(Str::random(40)),
                'role_id' => Role::where('slug', 'teacher')->firstOrFail()->id,
            ]);
            $teacher->update(['user_id' => $user->id, 'user_created' => true]);

            // An inactive teacher can't log in, so there is nothing to tell them yet.
            if ($teacher->isActive()) {
                MailLater::to($email, new AcademyMessage(
                    'Your teacher account is ready',
                    "You can now use the Al Mairaaj teacher portal. You log in with {$email}.\n\nFirst choose your password: open ".route('forgot.password')." and enter this email. We will send you a code, and then you can set your password.",
                    $teacher->name,
                    'teacher',
                ));
            }
        });

        return null;
    }

    /**
     * Copy the approved application's (and its docs') data into a
     * TeacherProfile row, creating it the first time a teacher is approved
     * and refreshing it on every subsequent approval. This becomes the
     * teacher's own editable profile going forward.
     */
    public function syncProfile(Teacher $teacher, TeacherApplication $application): void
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
                // Not undone by approving again: they log in with it.
                'email' => $teacher->profile?->email ?: $application->email,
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
}
