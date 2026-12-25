<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\LiveClass;
use App\Models\Student;
use App\Models\StudentWallet;
use App\Models\Teacher;
use App\Models\TeacherApplication;
use App\Models\TeacherProfile;
use App\Support\PersonName;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TeacherVisibilityTest extends TestCase
{
    use UsesTestSchema;

    private Teacher $teacher;
    private Student $student;
    private Batch $batch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSchema();
        $this->setUpBatchSchema();
        (require database_path('migrations/2026_12_24_100000_create_batch_curriculum_subject_table.php'))->up();
        $this->setUpClassSchema();
        Schema::create('subjects', fn (Blueprint $t) => $t->id());
        Schema::create('courses', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('teacher_id')->nullable();
        });

        $subject = $this->makeSubject('CAIE', 'O Level', '5054');
        $this->teacher = $this->makeTeacher('bilal AHMED');
        $this->teacher->update(['application_id' => TeacherApplication::create(['name' => 'bilal ahmed', 'status' => 'approved', 'agree' => 'yes'])->id]);
        TeacherProfile::create(['teacher_id' => $this->teacher->id, 'name' => 'bilal ahmed', 'email' => 'b@example.test', 'gender' => 'male', 'whatsapp_number' => '0300 1234567']);
        DB::table('allowed_classes')->insert(['teacher_id' => $this->teacher->id, 'grade_id' => $subject->grade_id, 'curriculum_subject_ids' => json_encode([$subject->id])]);
        $this->batch = Batch::createForClasses(['title' => 'Physics', 'teacher_id' => $this->teacher->id, 'status' => 'active', 'start_date' => '2027-01-01', 'end_date' => '2027-03-01', 'price' => 0], [$subject->id], $subject->grade_id);
        $this->student = $this->makeStudent();
    }

    private function switchTo(bool $active): void
    {
        $this->actingAs($this->makeUser('admin', 'Admin'))
            ->put("/admin/teacher/{$this->teacher->id}/active", ['is_active' => $active ? 1 : 0])
            ->assertRedirect()->assertSessionHas('success');
        auth()->logout();
        $this->teacher->refresh();
    }

    public function test_teachers_start_active(): void
    {
        $this->assertTrue($this->teacher->fresh()->isActive());
        $this->assertTrue(Teacher::first()->isActive()); // existed before the switch did
    }

    public function test_an_inactive_teacher_is_hidden_from_students(): void
    {
        $names = fn () => array_column($this->actingAs($this->student->user)->getJson('/api/student/teachers-data')->assertOk()->json('teachers'), 'name');
        $this->assertContains('Bilal Ahmed', $names());

        $this->switchTo(false);
        $this->assertNotContains('Bilal Ahmed', $names());
        $this->getJson("/api/student/teacher-profile-data/{$this->teacher->id}")->assertNotFound();
        $this->getJson('/api/student/browse-live-classes-data')->assertOk()->assertJsonCount(0, 'batches');
        $this->getJson("/api/student/live-class-batch/{$this->batch->id}")->assertNotFound();
        $this->post("/live-class-batch-enroll/{$this->batch->id}")->assertNotFound();

        $this->switchTo(true);
        $this->assertContains('Bilal Ahmed', $names());
        $this->getJson('/api/student/browse-live-classes-data')->assertJsonCount(1, 'batches');
    }

    public function test_students_already_enrolled_keep_their_batch(): void
    {
        $this->enroll($this->student, $this->batch);
        $class = LiveClass::create(['title' => 'Forces', 'class_date' => '2027-01-10', 'start_time' => '17:00', 'end_time' => '18:00', 'status' => 'scheduled', 'price' => 300]);
        $class->batches()->attach($this->batch->id);
        $chat = $this->actingAs($this->student->user)->postJson('/api/chat/conversations', ['batch_id' => $this->batch->id, 'type' => 'public'])->json('conversation_id');

        $this->switchTo(false);
        $this->actingAs($this->student->user)->getJson("/api/student/live-class-batch/{$this->batch->id}")
            ->assertOk()->assertJsonPath('batch.teacher.is_active', false)->assertJsonCount(1, 'live_classes');

        // Chats become read only, and nobody can pay for another class.
        $this->getJson("/api/chat/conversations/{$chat}/messages")->assertOk()->assertJson(['can_send' => false]);
        $this->postJson("/api/chat/conversations/{$chat}/messages", ['body' => 'Hello'])->assertForbidden();
        $this->post("/live-class-enroll/{$class->id}")->assertRedirect()->assertSessionHas('error');
        $this->assertSame(0, DB::table('live_class_enrollments')->count());
    }

    public function test_an_inactive_teacher_cannot_log_in_and_is_logged_out(): void
    {
        $login = fn () => $this->postJson('/login-auth', ['email' => $this->teacher->user->email, 'password' => 'secret']);
        $login()->assertOk()->assertJson(['status' => 'success']);
        $this->getJson('/api/teacher/dashboard-data')->assertOk();
        auth()->logout();

        $this->switchTo(false);
        $login()->assertStatus(403)->assertJson(['message' => 'Your account is inactive. Please contact the academy.']);
        $this->assertGuest();

        // Someone who was already logged in.
        $this->actingAs($this->teacher->user->fresh())->get('/teacher/dashboard')->assertRedirect('/login?inactive=1');
        $this->assertGuest();
        $this->actingAs($this->teacher->user->fresh())->getJson('/api/teacher/dashboard-data')->assertUnauthorized();

        $this->switchTo(true);
        $login()->assertOk()->assertJson(['status' => 'success']);
    }

    public function test_only_admins_can_switch_teachers(): void
    {
        foreach ([$this->student->user, $this->teacher->user] as $user) {
            $this->actingAs($user)->put("/admin/teacher/{$this->teacher->id}/active", ['is_active' => 0])->assertForbidden();
        }
        $this->assertTrue($this->teacher->fresh()->isActive());
    }

    public function test_admin_pages_show_the_teacher(): void
    {
        $this->enroll($this->student, $this->batch);
        $admin = $this->makeUser('admin', 'Admin');
        $this->actingAs($admin)->get('/admin/teachers')->assertOk()->assertSee('Bilal Ahmed')->assertSee('Make inactive');
        $this->get("/admin/teachers/{$this->teacher->id}")->assertOk()
            ->assertSee('Application approved')->assertSee('wa.me/923001234567')->assertSee('1 student')->assertSee('CAIE - O Level');

        $this->teacher->update(['is_active' => false]);
        $this->get("/admin/teachers/{$this->teacher->id}")->assertOk()->assertSee('Hidden from students')->assertSee('Make active');
    }

    public function test_creating_a_login_with_a_used_email_explains_the_problem(): void
    {
        $new = Teacher::create(['name' => 'sana tariq']);
        $this->actingAs($this->makeUser('admin', 'Admin'));
        $this->post("/admin/teacher/{$new->id}/create-user", ['email' => $this->student->email, 'password' => 'Secret@123'])->assertSessionHas('error', 'Another account already uses that email.');
        $this->post("/admin/teacher/{$new->id}/create-user", ['email' => 'sana@example.test', 'password' => 'Secret@123'])->assertSessionHas('success');
        $this->assertSame('Sana Tariq', $new->fresh()->user->name);
    }

    public function test_teacher_names_are_capitalised_everywhere(): void
    {
        $this->assertSame('Ahmed Raza', Teacher::first()->name); // tidied by the migration
        $this->assertSame(['Bilal Ahmed', 'Bilal Ahmed', 'Bilal Ahmed'], [$this->teacher->name, $this->teacher->profile->name, $this->teacher->application->name]);

        // The login account follows a change of name.
        $this->teacher->update(['name' => 'BILAL  AHMED khan']);
        $this->assertSame('Bilal Ahmed Khan', $this->teacher->user->fresh()->name);

        foreach ([
            'S.M. RAZA' => 'S.M. Raza', 'SM Zaidi' => 'SM Zaidi', 'McDonald khan' => 'McDonald Khan', 'al-hassan' => 'Al-Hassan', 'MUHAMMAD' => 'Muhammad', 'محمد علی' => 'محمد علی',
        ] as $typed => $expected) {
            $this->assertSame($expected, PersonName::format($typed));
        }
    }
}
