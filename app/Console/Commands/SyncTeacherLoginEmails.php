<?php

namespace App\Console\Commands;

use App\Models\Teacher;
use Illuminate\Console\Command;

class SyncTeacherLoginEmails extends Command
{
    protected $signature = 'teachers:sync-login-emails {--force : Make the change instead of only showing it}';

    protected $description = "Make every teacher's login email the one on their profile, and email them about it";

    public function handle(): int
    {
        $force = (bool) $this->option('force');
        $rows = [];

        foreach (Teacher::whereNotNull('user_id')->with(['user', 'profile'])->orderBy('name')->get() as $teacher) {
            $login = $teacher->user?->email;
            $profile = $teacher->profile?->email;

            if (! $login || ($profile && strcasecmp($login, $profile) === 0)) {
                continue;
            }

            $rows[] = [$teacher->id, $teacher->name, $login, $profile ?: '-', match (true) {
                ! $profile => 'NOT CHANGED: no email on the profile',
                $teacher->emailTaken($profile) => 'NOT CHANGED: another account uses the profile email',
                ! $force => 'will change',
                default => $teacher->syncLoginEmail() ? 'changed' : 'NOT CHANGED',
            }];
        }

        if (! $rows) {
            $this->info("Every teacher already logs in with their profile's email.");

            return self::SUCCESS;
        }

        $this->table(['ID', 'Teacher', 'Login email now', 'Profile email', 'Result'], $rows);
        $force ? $this->info('Done.') : $this->warn('Preview only, nothing changed. Run again with --force to do it.');

        return self::SUCCESS;
    }
}
