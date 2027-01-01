<?php

namespace Tests\Feature;

use App\Models\Board;
use App\Models\Grade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ExamBoardsTest extends TestCase
{
    use UsesTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSchema();
        $this->setUpBatchSchema();
        Schema::hasTable('subjects') || Schema::create('subjects', function ($table) {
            $table->id();
            $table->string('name');
        });
        foreach (['boards', 'grades'] as $name) {
            if (! Schema::hasColumn($name, 'is_active')) {
                Schema::table($name, fn ($table) => $table->boolean('is_active')->default(0));
            }
        }
    }

    private function migration(): object
    {
        return require database_path('migrations/2027_01_01_100000_rename_intermediate_to_biek_and_add_fbise.php');
    }

    public function test_intermediate_becomes_biek_and_fbise_is_added(): void
    {
        $subject = $this->makeSubject('Intermediate', 'X-I', '1');
        $old = $subject->grade->board_id;
        $aku = Board::create(['name' => 'AKU EB', 'slug' => 'aku-eb']);
        Grade::create(['board_id' => $aku->id, 'name' => 'SSC I', 'slug' => 'ssc-1']);

        $this->migration()->up();
        $this->migration()->up(); // running it twice adds nothing

        $biek = Board::find($old);
        $this->assertSame(['BIEK', 'biek', 'BIEK (Board of Intermediate Education Karachi)'], [$biek->name, $biek->slug, $biek->label]);
        $this->assertSame($old, $subject->fresh()->grade->board_id);
        $this->assertSame('BIEK X-I', explode(' · ', $subject->fresh()->student_label)[0]);

        $fbise = Board::where('name', 'FBISE')->sole();
        $this->assertSame('Federal Board of Intermediate and Secondary Education', $fbise->full_name);
        $this->assertSame(['SSC I' => 'ssc-1', 'SSC II' => 'ssc-ii', 'HSSC I' => 'hssc-i', 'HSSC II' => 'hssc-ii'], $fbise->grades()->orderBy('id')->pluck('slug', 'name')->all());
        $this->assertSame(4, DB::table('grades')->where('board_id', $fbise->id)->where('is_active', 1)->count());
        $this->assertSame('AKU EB', $aku->fresh()->label);

        $fix = require database_path('migrations/2027_01_01_110000_fix_fbise_ids_and_name_boards.php');
        $ids = fn () => Grade::where('board_id', $fbise->id)->pluck('id')->all();
        $before = $ids();
        $fix->up(); // nothing is wrong here, so only the names are added
        $this->assertSame($before, $ids());
        $this->assertSame('AKU EB (Aga Khan University Examination Board)', $aku->fresh()->label);

        $this->migration()->down();
        $this->assertSame(['Intermediate', 'AKU EB'], Board::orderBy('id')->pluck('name')->all());
    }

    public function test_teachers_see_the_full_names_when_they_apply(): void
    {
        $this->makeSubject('Intermediate', 'X-I', '1');
        $this->migration()->up();
        $this->get('/register-as-a-teacher')->assertOk()
            ->assertSee('X-I - BIEK (Board of Intermediate Education Karachi)')
            ->assertSee('HSSC II - FBISE (Federal Board of Intermediate and Secondary Education)')
            ->assertDontSee('- Intermediate');
    }
}
