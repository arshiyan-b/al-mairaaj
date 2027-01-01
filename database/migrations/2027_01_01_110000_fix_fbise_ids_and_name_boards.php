<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The live boards and grades tables don't number their own rows, so FBISE and
 * its grades were first added with the id of a row that already existed. Give
 * them their own, and add the full names of CAIE and AKU EB.
 */
return new class extends Migration
{
    private const GRADES = ['SSC I', 'SSC II', 'HSSC I', 'HSSC II'];

    public function up(): void
    {
        DB::transaction(function () {
            $boardId = $this->ownId('boards', fn () => DB::table('boards')->where('name', 'FBISE'));

            if ($boardId) {
                // Only AKU EB has grades with these names, so any others are FBISE's.
                $akuId = DB::table('boards')->where('name', 'AKU EB')->value('id');
                foreach (self::GRADES as $name) {
                    $grade = fn () => DB::table('grades')->where('name', $name)->where('board_id', '!=', $akuId ?? 0);
                    if ($akuId === null || $grade()->count() !== 1) {
                        throw new RuntimeException("Expected one FBISE grade called {$name}, found {$grade()->count()}. Nothing was changed.");
                    }
                    $this->ownId('grades', $grade);
                    $grade()->update(['board_id' => $boardId]);
                }
            }

            DB::table('boards')->where('name', 'CAIE')->update(['full_name' => 'Cambridge Assessment International Education']);
            DB::table('boards')->where('name', 'AKU EB')->update(['full_name' => 'Aga Khan University Examination Board']);
        });
    }

    /** The row's id, after giving it a new one if another row has the same. */
    private function ownId(string $table, Closure $row): ?int
    {
        $id = $row()->value('id');

        if ($id !== null && DB::table($table)->where('id', $id)->count() > 1) {
            $row()->update(['id' => $id = DB::table($table)->max('id') + 1]);
        }

        return $id;
    }

    public function down(): void
    {
        DB::table('boards')->whereIn('name', ['CAIE', 'AKU EB'])->update(['full_name' => null]);
    }
};
