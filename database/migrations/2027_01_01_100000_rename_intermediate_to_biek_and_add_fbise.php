<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Boards get a full name next to their short one. "Intermediate" is BIEK, and
 * FBISE is new, with the same four grades as AKU EB (SSC I to HSSC II).
 */
return new class extends Migration
{
    private const BIEK = ['name' => 'BIEK', 'slug' => 'biek', 'full_name' => 'Board of Intermediate Education Karachi'];
    private const FBISE = ['name' => 'FBISE', 'slug' => 'fbise', 'full_name' => 'Federal Board of Intermediate and Secondary Education'];
    private const GRADES = ['SSC I' => 'ssc-i', 'SSC II' => 'ssc-ii', 'HSSC I' => 'hssc-i', 'HSSC II' => 'hssc-ii'];

    public function up(): void
    {
        if (! Schema::hasColumn('boards', 'full_name')) {
            Schema::table('boards', fn (Blueprint $table) => $table->string('full_name')->nullable()->after('name'));
        }

        DB::transaction(function () {
            // The same row keeps its grades, subjects, batches and teachers.
            DB::table('boards')->whereIn('name', ['Intermediate', 'BIEK'])->update(self::BIEK + ['updated_at' => now()]);

            if (DB::table('boards')->where('name', 'FBISE')->exists()) {
                DB::table('boards')->where('name', 'FBISE')->update(['full_name' => self::FBISE['full_name']]);

                return;
            }

            $new = fn (string $table) => ['created_at' => now(), 'updated_at' => now()]
                + (Schema::hasColumn($table, 'is_active') ? ['is_active' => 1] : []);
            $boardId = DB::table('boards')->insertGetId(self::FBISE + $new('boards'));

            // Spell the grades' links the way AKU EB's are.
            $akuId = DB::table('boards')->where('name', 'AKU EB')->value('id');
            $slugs = DB::table('grades')->where('board_id', $akuId)->pluck('slug', 'name');
            foreach (self::GRADES as $name => $slug) {
                DB::table('grades')->insert(['board_id' => $boardId, 'name' => $name, 'slug' => $slugs[$name] ?? $slug] + $new('grades'));
            }
        });
    }

    public function down(): void
    {
        $fbise = DB::table('boards')->where('name', 'FBISE')->value('id');
        $grades = DB::table('grades')->where('board_id', $fbise)->pluck('id');
        if (DB::table('curriculum_subjects')->whereIn('grade_id', $grades)->doesntExist()) {
            DB::table('grades')->whereIn('id', $grades)->delete();
            DB::table('boards')->where('id', $fbise)->delete();
        }
        DB::table('boards')->where('name', 'BIEK')->update(['name' => 'Intermediate', 'slug' => 'intermediate']);
        Schema::table('boards', fn (Blueprint $table) => $table->dropColumn('full_name'));
    }
};
