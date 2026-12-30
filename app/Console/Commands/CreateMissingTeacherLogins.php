<?php

namespace App\Console\Commands;

use App\Models\Teacher;
use App\Models\TeacherApplication;
use App\Services\TeacherAccountService;
use Illuminate\Console\Command;

class CreateMissingTeacherLogins extends Command
{
    protected $signature = 'teachers:create-missing-logins {--force : Make the change instead of only showing it}';

    protected $description = 'Give every approved teacher without a login one, and email them how to choose a password';

    public function handle(TeacherAccountService $accounts): int
    {
        $force = (bool) $this->option('force');
        $rows = [];

        // Approved, but never made into a teacher.
        foreach (TeacherApplication::where('status', 'approved')->doesntHave('teacher')->get() as $application) {
            if ($force) {
                $accounts->approve($application);
            } else {
                $taken = (new Teacher)->emailTaken((string) $application->email);
                $rows[] = ['-', $application->name, $application->email ?: '-', $taken ? 'NO LOGIN: Another account already uses that email.' : 'will get a teacher record and a login'];
            }
        }

        $missing = Teacher::whereNull('user_id')->with(['profile', 'application'])->orderBy('name')->get()
            // Teachers added without an application count as approved.
            ->filter(fn ($teacher) => ! $teacher->application || $teacher->application->status === 'approved');

        foreach ($missing as $teacher) {
            $problem = $force ? $accounts->createLogin($teacher) : $accounts->loginProblem($teacher);
            $rows[] = [$teacher->id, $teacher->name, $teacher->profile?->email ?: $teacher->application?->email ?: '-', match (true) {
                $problem !== null => "NO LOGIN: {$problem}",
                ! $teacher->isActive() => ($force ? 'login created' : 'will get a login').', not emailed (inactive)',
                default => $force ? 'login created and emailed' : 'will get a login and an email',
            }];
        }

        if (! $rows) {
            $this->info('Every approved teacher has a login.');

            return self::SUCCESS;
        }

        $this->table(['ID', 'Teacher', 'Email', 'Result'], $rows);
        $force ? $this->info('Done.') : $this->warn('Preview only, nothing changed. Run again with --force to do it.');

        return self::SUCCESS;
    }
}
