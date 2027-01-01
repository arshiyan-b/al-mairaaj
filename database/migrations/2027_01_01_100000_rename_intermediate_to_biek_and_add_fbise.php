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
            DB::table('boards')->whereIn('name', ['Intermediate', 'BIEK'])->update(self::BIEK);

            if (DB::table('boards')->where('name', 'FBISE')->exists()) {
                DB::table('boards')->where('name', 'FBISE')->update(['full_name' => self::FBISE['full_name']]);

                return;
            }

            DB::table('boards')->insert($this->row('boards', self::FBISE));
            $boardId = DB::table('boards')->where('name', 'FBISE')->value('id');

            // Spell the grades' links the way AKU EB's are, unless every link has to be different.
            $akuId = DB::table('boards')->where('name', 'AKU EB')->value('id');
            $slugs = DB::table('grades')->where('board_id', $akuId)->pluck('slug', 'name');
            $unique = collect(Schema::getIndexes('grades'))->contains(fn ($index) => $index['unique'] && $index['columns'] === ['slug']);
            foreach (self::GRADES as $name => $slug) {
                DB::table('grades')->insert($this->row('grades', [
                    'board_id' => $boardId, 'name' => $name, 'slug' => $unique ? "fbise-{$slug}" : ($slugs[$name] ?? $slug),
                ]));
            }
        });
    }

    /**
     * These tables were made by hand, so their other columns differ between
     * environments: fill in only the ones that are there, and take anything
     * else that is required from an existing row.
     */
    private function row(string $table, array $values): array
    {
        $columns = collect(Schema::getColumns($table))->keyBy('name');
        $values += array_intersect_key(['is_active' => 1, 'created_at' => now(), 'updated_at' => now()], $columns->all());
        $example = (array) DB::table($table)->first();

        // Some of them don't number their own rows.
        if (! $columns['id']['auto_increment']) {
            $values['id'] = DB::table($table)->max('id') + 1;
        }

        foreach ($columns as $name => $column) {
            if (! array_key_exists($name, $values) && ! $column['nullable'] && $column['default'] === null && ! $column['auto_increment']) {
                $values[$name] = $example[$name] ?? '';
            }
        }

        return $values;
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
