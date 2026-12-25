<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\ChatConversation;
use App\Models\LiveClass;
use App\Models\LiveClassEnrollment;
use App\Models\Student;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StudentLiveClassesTest extends TestCase
{
    use UsesTestSchema;

    private Student $student;
    private int $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSchema();
        $this->setUpBatchSchema();
        (require database_path('migrations/2026_12_24_100000_create_batch_curriculum_subject_table.php'))->up();
        $this->setUpClassSchema();
        $this->student = $this->makeStudent();
        $this->subject = $this->makeSubject('CAIE', 'O Level', '5054')->id;
    }

    private function batch(string $title, bool $enrolled = true): Batch
    {
        $batch = Batch::create(['title' => $title, 'teacher_id' => $this->makeTeacher("Sir $title")->id, 'start_date' => '2027-01-01', 'end_date' => '2027-03-01']);
        $batch->setClasses([$this->subject]);
        if ($enrolled) {
            $this->enroll($this->student, $batch);
        }

        return $batch;
    }

    private function addClass(array $batches, bool $enrolled = true, string $date = '2027-01-10'): LiveClass
    {
        $class = LiveClass::create(['title' => 'Forces', 'class_date' => $date, 'start_time' => '17:00', 'end_time' => '18:00', 'status' => 'scheduled', 'price' => 300]);
        $class->batches()->attach(array_map(fn ($b) => $b->id, $batches));
        if ($enrolled) {
            LiveClassEnrollment::create(['live_class_id' => $class->id, 'student_id' => $this->student->id, 'status' => 'enrolled']);
        }

        return $class;
    }

    private function queries(string $url): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->student->user->fresh())->getJson($url)->assertOk();

        return count(DB::getQueryLog());
    }

    public function test_the_number_of_queries_does_not_grow_with_the_number_of_classes(): void
    {
        $batch = $this->batch('Physics');
        $this->addClass([$batch]);
        $pages = ['/api/student/live-classes-data', "/api/student/live-class-batch/{$batch->id}"];
        array_map(fn ($url) => $this->queries($url), $pages); // the first run also loads the login
        $before = array_map(fn ($url) => $this->queries($url), $pages);

        foreach (range(1, 15) as $day) {
            $this->addClass([$batch], date: "2027-02-$day");
        }

        $this->assertSame($before, array_map(fn ($url) => $this->queries($url), $pages));
        $this->assertLessThan(20, max($before));
    }

    public function test_the_overview_lists_my_batches_and_classes(): void
    {
        $other = $this->batch('Shared', enrolled: false);
        $mine = $this->batch('Physics');
        $this->addClass([$other, $mine]);
        $this->addClass([$mine], enrolled: false);

        $group = ChatConversation::create(['type' => 'public', 'room_key' => "batch:{$mine->id}", 'batch_id' => $mine->id, 'teacher_id' => $mine->teacher_id]);
        $group->messages()->create(['user_id' => $mine->teacher->user_id, 'body' => 'Welcome']);

        $this->actingAs($this->student->user)->getJson('/api/student/live-classes-data')->assertOk()
            ->assertJsonCount(1, 'batches')
            ->assertJsonPath('batches.0.unread', 1)
            ->assertJsonPath('batches.0.for_classes.0', 'CAIE O Level · 5054 - Physics')
            ->assertJsonCount(1, 'classes')
            ->assertJsonPath('classes.0.batch_id', $mine->id) // the shared class opens my batch
            ->assertJsonPath('classes.0.starts_at', '2027-01-10T17:00:00+05:00');
    }

    public function test_the_batch_page_never_contains_meeting_details(): void
    {
        $batch = $this->batch('Physics');
        $this->addClass([$batch]);
        $this->addClass([$batch], enrolled: false);

        $response = $this->actingAs($this->student->user)->getJson("/api/student/live-class-batch/{$batch->id}")->assertOk()
            ->assertJsonPath('live_classes.*.is_enrolled', [true, false])
            ->assertJsonPath('wallet_balance', 0);
        $this->assertStringNotContainsString('meeting', $response->getContent());
    }

    public function test_enrolling_twice_never_charges_twice(): void
    {
        $class = $this->addClass([$this->batch('Physics')]);

        $this->actingAs($this->student->user)->post("/live-class-enroll/{$class->id}")
            ->assertRedirect()->assertSessionHas('success', 'You are already enrolled in "Forces".');
        $this->assertSame(1, LiveClassEnrollment::count());
    }

    public function test_a_failed_payment_leaves_no_enrollment(): void
    {
        $class = $this->addClass([$this->batch('Physics')], enrolled: false);
        $this->student->wallet()->create(['balance' => 1000]);

        // There is no transactions table here, so the payment fails half way.
        $this->actingAs($this->student->user)->post("/live-class-enroll/{$class->id}")->assertStatus(500);
        $this->assertSame(0, LiveClassEnrollment::count());
        $this->assertEquals(1000, $this->student->wallet()->first()->balance);
    }
}
