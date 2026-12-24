<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\CurriculumSubject;
use App\Models\LiveClass;
use App\Models\Teacher;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CsvImportTest extends TestCase
{
    use UsesTestSchema;

    private const URL = '/admin/live_class_batches/caie/o-level';
    private const HEADER = "title,classes,teacher,price,total_classes,start_date,end_date,description\n";

    private CurriculumSubject $oLevel;
    private CurriculumSubject $igcse;
    private Teacher $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSchema();
        $this->setUpBatchSchema();
        (require database_path('migrations/2026_12_24_100000_create_batch_curriculum_subject_table.php'))->up();

        Schema::create('live_classes', function (Blueprint $t) {
            $t->id();
            foreach (['title', 'description', 'meeting_provider', 'class_date', 'start_time', 'end_time', 'duration', 'status', 'price', 'meeting_detail_id'] as $c) {
                $t->string($c)->nullable();
            }
            $t->timestamps();
        });
        Schema::create('batch_live_class', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('batch_id');
            $t->unsignedBigInteger('live_class_id');
            $t->timestamps();
        });
        Schema::create('meeting_details', function (Blueprint $t) {
            $t->id();
            foreach (['live_class_id', 'meeting_id', 'link', 'password', 'deleted_at'] as $c) {
                $t->string($c)->nullable();
            }
            $t->timestamps();
        });

        // The admin menu shows how many top-ups are waiting.
        Schema::create('topup_requests', function (Blueprint $t) {
            $t->id();
            $t->string('status')->nullable();
        });

        $this->oLevel = $this->makeSubject('CAIE', 'O Level', '5054');
        $this->igcse = $this->makeSubject('Pearson', 'IGCSE', '4PH1');
        $this->teacher = $this->makeTeacher('Sir Bilal');
        DB::table('allowed_classes')->insert(['teacher_id' => $this->teacher->id, 'curriculum_subject_ids' => json_encode([$this->oLevel->id, $this->igcse->id])]);

        $this->actingAs($this->makeUser('admin', 'Admin'));
    }

    private function preview(string $url, string $csv)
    {
        return $this->post($url.'/csv/preview', ['csv' => UploadedFile::fake()->createWithContent('rows.csv', $csv)]);
    }

    private function import(string $url, string $csv)
    {
        $page = $this->preview($url, $csv)->assertOk();
        $this->assertSame(0, $page->viewData('badRows'), json_encode(array_column($page->viewData('rows'), 'errors')));

        return $this->post($url.'/csv/import', ['rows' => $page->viewData('payload')]);
    }

    private function errors(string $url, string $csv): string
    {
        $page = $this->preview($url, $csv)->assertOk();

        return implode(' | ', array_merge(...array_column($page->viewData('rows'), 'errors')));
    }

    private function batch(): Batch
    {
        return Batch::createForClasses([
            'title' => 'Physics', 'teacher_id' => $this->teacher->id, 'start_date' => '2027-01-01', 'end_date' => '2027-03-01', 'total_classes' => 10,
        ], [$this->oLevel->id], $this->oLevel->grade_id);
    }

    public function test_the_demo_files_can_be_uploaded_as_they_are(): void
    {
        $demo = $this->get(self::URL.'/csv/demo')->assertOk()->assertDownload()->streamedContent();
        $this->import(self::URL, $demo)->assertRedirect(self::URL)->assertSessionHas('success');

        $batch = Batch::sole();
        $this->assertSame([$this->oLevel->id, $this->igcse->id], $batch->curriculumSubjects->modelKeys());

        $url = self::URL."/{$batch->id}";
        $demo = $this->get($url.'/csv/demo')->assertOk()->assertDownload()->streamedContent();
        $this->import($url, $demo)->assertRedirect($url);

        $this->assertSame(3, $batch->liveClasses()->count());
        $class = LiveClass::first();
        $this->assertEquals(60, $class->duration);
        $this->assertNotEmpty($class->meetingDetail->link);
    }

    public function test_previewing_saves_nothing(): void
    {
        $this->preview(self::URL, self::HEADER.'A,5054,Sir Bilal,100,10,2027-01-01,2027-02-01,')->assertOk()->assertSee('1 batch ready to add');
        $this->assertSame(0, Batch::count());
    }

    public function test_files_as_excel_saves_them(): void
    {
        // Semicolons (so the class list is quoted), BOM, Windows line ends, local dates, blank trailing rows
        $csv = "\xEF\xBB\xBFTitle;Classes;Teacher;Price;Total Classes;Start Date;End Date\r\n"
            ."Joint;\"caie - o level: 5054 - physics; 4PH1\";SIR  bilal;5,000;24;05/01/2027;31-Mar-27\r\n;;;;;;\r\n";
        $this->import(self::URL, $csv)->assertSessionHas('success');

        $batch = Batch::sole();
        $this->assertStringStartsWith('2027-01-05', $batch->start_date);
        $this->assertStringStartsWith('2027-03-31', $batch->end_date);
        $this->assertEquals(5000, $batch->price);
        $this->assertCount(2, $batch->curriculumSubjects);
    }

    public function test_one_bad_row_stops_the_whole_file(): void
    {
        $page = $this->preview(self::URL, self::HEADER
            ."Good,5054,Sir Bilal,100,10,2027-01-01,2027-02-01,\n"
            ."Bad,Chemistry,Nobody,100,0,31/02/2027,2027-02-01,\n");

        $page->assertOk()->assertSee('1 of 2 rows needs fixing');
        $this->assertSame([], $page->viewData('rows')[0]['errors']);
        $errors = implode(' ', $page->viewData('rows')[1]['errors']);
        foreach (['Chemistry', 'Nobody', 'total classes', 'start date'] as $word) {
            $this->assertStringContainsString($word, $errors);
        }

        $this->post(self::URL.'/csv/import', ['rows' => $page->viewData('payload')])->assertOk()->assertSee('needs fixing');
        $this->assertSame(0, Batch::count());
    }

    public function test_unclear_or_unsuitable_rows_are_explained(): void
    {
        $row = fn ($classes, $teacher = 'Sir Bilal') => self::HEADER."X,{$classes},{$teacher},,10,2027-01-01,2027-02-01,\n";

        $this->assertStringContainsString('At least one class must be CAIE - O Level', $this->errors(self::URL, $row('4PH1')));

        CurriculumSubject::create(['grade_id' => $this->oLevel->grade_id, 'code' => '9999', 'name' => 'Physics']);
        $this->assertStringContainsString('could be', $this->errors(self::URL, $row('Physics')));

        $second = $this->makeTeacher('Sir Bilal');
        DB::table('allowed_classes')->insert(['teacher_id' => $second->id, 'curriculum_subject_ids' => json_encode([$this->igcse->id])]);
        $this->assertStringContainsString('email', $this->errors(self::URL, $row('5054')));
        $this->assertStringContainsString('not assigned', $this->errors(self::URL, $row('5054', $second->user->email)));
        $this->assertSame('', $this->errors(self::URL, $row('5054', $this->teacher->user->email)));
    }

    public function test_uploading_the_same_file_twice_does_not_duplicate(): void
    {
        $csv = self::HEADER."A,5054,Sir Bilal,100,10,2027-01-01,2027-02-01,\n";
        $this->import(self::URL, $csv);
        $this->assertStringContainsString('already has a batch', $this->errors(self::URL, $csv));
        $this->assertStringContainsString('same batch as row 2', $this->errors(self::URL, str_replace('A,', 'B,', $csv)."B,5054,Sir Bilal,100,10,2027-01-01,2027-02-01,\n"));
    }

    public function test_live_class_rows(): void
    {
        $url = self::URL.'/'.$this->batch()->id;
        $header = "title,class_date,start_time,end_time,price\n";

        $this->import($url, $header."Intro,15/01/2027,5:00 PM,6:30 pm,300\n")->assertRedirect($url);
        $class = LiveClass::sole();
        $this->assertSame(['2027-01-15', '17:00', '18:30'], [$class->class_date->format('Y-m-d'), $class->start_time->format('H:i'), $class->end_time->format('H:i')]);
        $this->assertSame(['jitsi', 'scheduled'], [$class->meeting_provider, $class->status]);

        $this->assertStringContainsString('already has a class at that time', $this->errors($url, $header."Again,2027-01-15,17:00,18:00,300\n"));
        $this->assertStringContainsString('after the start time', $this->errors($url, $header."Late,2027-01-16,17:00,16:00,300\n"));
        $this->assertStringContainsString('start time', $this->errors($url, $header."Odd,2027-01-16,25:00,16:00,300\n"));
    }

    public function test_zoom_rows(): void
    {
        $url = self::URL.'/'.$this->batch()->id;
        $header = "title,class_date,start_time,end_time,price,meeting_provider,meeting_link,meeting_id,meeting_password\n";
        $this->import($url, $header."Z,2027-01-15,17:00,18:00,300,Zoom,https://zoom.us/j/123,123,abc\n")->assertRedirect($url);

        $detail = LiveClass::sole()->meetingDetail;
        $this->assertSame(['https://zoom.us/j/123', '123', 'abc'], [$detail->link, $detail->meeting_id, $detail->password]);

        $this->assertStringContainsString('need their meeting link', $this->errors($url, $header."Z,2027-01-16,17:00,18:00,300,zoom,,,\n"));
    }

    public function test_the_form_keeps_the_zoom_link(): void
    {
        $this->post('/admin/live_class/store', [
            'batch_id' => $this->batch()->id, 'title' => 'Z', 'price' => 300, 'description' => '', 'duration' => 60, 'status' => 'scheduled',
            'class_date' => '2027-01-15', 'start_time' => '17:00', 'end_time' => '18:00',
            'meeting_provider' => 'zoom', 'meeting_link' => 'https://zoom.us/j/9',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame('https://zoom.us/j/9', LiveClass::sole()->meetingDetail->link);
    }

    public function test_unusable_files_are_refused(): void
    {
        foreach (["PK\x03\x04rest" => 'Excel file', "title,teacher\nA,B\n" => 'Missing column', self::HEADER => 'no rows'] as $contents => $message) {
            $this->preview(self::URL, $contents)->assertRedirect();
            $this->assertStringContainsString($message, session('errors')->csv->first('csv'));
        }
        $this->post(self::URL.'/csv/preview')->assertSessionHasErrorsIn('csv', 'csv');
    }

    public function test_only_admins_can_import(): void
    {
        $this->actingAs($this->teacher->user);
        $this->get(self::URL.'/csv/demo')->assertStatus(403);
        $this->preview(self::URL, self::HEADER)->assertStatus(403);
    }
}
