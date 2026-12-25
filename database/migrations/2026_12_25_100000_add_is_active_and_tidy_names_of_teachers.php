<?php

use App\Support\PersonName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Approval says an application was accepted; is_active says whether the
     * teacher is shown to students and may log in right now. Everyone starts
     * active, so nothing changes until an admin switches someone off.
     */
    public function up(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            $table->boolean('is_active')->default(true);
        });

        // New names are tidied when saved; do the same for the existing ones.
        $this->tidy('teachers');
        $this->tidy('teacher_profiles');
        $this->tidy('teacher_applications');
        $this->tidy('users', DB::table('teachers')->whereNotNull('user_id')->pluck('user_id')->all());
    }

    private function tidy(string $table, ?array $ids = null): void
    {
        DB::table($table)
            ->when($ids !== null, fn ($query) => $query->whereIn('id', $ids))
            ->get(['id', 'name'])
            ->each(function ($row) use ($table) {
                $name = PersonName::format($row->name);
                if ($name !== $row->name) {
                    DB::table($table)->where('id', $row->id)->update(['name' => $name]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('teachers', fn (Blueprint $table) => $table->dropColumn('is_active'));
    }
};
