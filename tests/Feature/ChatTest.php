<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\BatchEnrollment;
use App\Models\ChatConversation;
use App\Models\Student;
use App\Models\Teacher;
use Tests\TestCase;

class ChatTest extends TestCase
{
    use UsesTestSchema;

    private Teacher $teacher;
    private Student $ayesha;
    private Student $omar;
    private Batch $batch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSchema();
        $this->setUpBatchSchema();
        $this->setUpClassSchema();
        $this->teacher = $this->makeTeacher();
        $this->batch = Batch::create(['title' => 'Physics', 'teacher_id' => $this->teacher->id]);
        $this->ayesha = $this->makeStudent('Ayesha', 'Khan');
        $this->omar = $this->makeStudent('Omar', 'Ali');
        $this->enroll($this->ayesha, $this->batch);
        $this->enroll($this->omar, $this->batch);
    }

    private function openChat(Student $student, string $type): int
    {
        return $this->actingAs($student->user)
            ->postJson('/api/chat/conversations', ['batch_id' => $this->batch->id, 'type' => $type])
            ->assertOk()->json('conversation_id');
    }

    public function test_private_chat_is_only_for_its_student_and_teacher(): void
    {
        $id = $this->openChat($this->ayesha, 'private');
        $this->postJson("/api/chat/conversations/{$id}/messages", ['body' => 'Hello sir'])->assertCreated();

        $this->actingAs($this->teacher->user)->getJson("/api/chat/conversations/{$id}/messages")
            ->assertOk()->assertJsonPath('messages.0.body', 'Hello sir')->assertJsonPath('messages.0.sender', 'Ayesha Khan');

        foreach ([$this->omar->user, $this->makeTeacher('Other')->user, $this->makeUser('admin', 'Admin')] as $outsider) {
            $this->actingAs($outsider)->getJson("/api/chat/conversations/{$id}/messages")->assertForbidden();
            $this->postJson("/api/chat/conversations/{$id}/messages", ['body' => 'x'])->assertForbidden();
        }

        $this->assertNotSame($id, $this->openChat($this->omar, 'private'));
    }

    public function test_group_chat_is_shared_and_hides_full_names_from_students(): void
    {
        $id = $this->openChat($this->ayesha, 'public');
        $this->assertSame($id, $this->openChat($this->omar, 'public'));
        $this->assertSame(1, ChatConversation::count());

        $this->postJson("/api/chat/conversations/{$id}/messages", ['body' => 'Is there class today?'])->assertCreated();

        $this->actingAs($this->ayesha->user)->getJson("/api/chat/conversations/{$id}/messages")
            ->assertOk()->assertJsonPath('messages.0.sender', 'Omar A.');
        $this->actingAs($this->teacher->user)->getJson("/api/chat/conversations/{$id}/messages")
            ->assertJsonPath('messages.0.sender', 'Omar Ali');
    }

    public function test_unread_counts(): void
    {
        $private = $this->openChat($this->ayesha, 'private');
        $this->postJson("/api/chat/conversations/{$private}/messages", ['body' => 'one']);
        $this->postJson("/api/chat/conversations/{$private}/messages", ['body' => 'two']);
        $this->getJson('/api/chat/unread')->assertJson(['unread' => 0]);

        $this->actingAs($this->teacher->user)->getJson('/api/chat/unread')->assertJson(['unread' => 2]);
        $this->getJson('/api/chat/conversations')->assertJsonPath('batches.0.private.0.unread', 2)->assertJsonPath('batches.0.private.0.name', 'Ayesha Khan');
        $this->getJson("/api/chat/conversations/{$private}/messages");
        $this->getJson('/api/chat/unread')->assertJson(['unread' => 0]);

        // A teacher's post reaches everyone in the batch, even before they open the group.
        $group = $this->getJson('/api/chat/conversations')->json('batches.0.group.conversation_id');
        $this->postJson("/api/chat/conversations/{$group}/messages", ['body' => 'Welcome'])->assertCreated();
        $this->actingAs($this->omar->user)->getJson('/api/chat/unread')->assertJson(['unread' => 1]);
        $this->getJson('/api/chat/conversations')->assertJsonPath('batches.0.group.unread', 1)->assertJsonPath('batches.0.private', null);
    }

    public function test_deleting_messages(): void
    {
        $public = $this->openChat($this->ayesha, 'public');
        $mine = $this->postJson("/api/chat/conversations/{$public}/messages", ['body' => 'a'])->json('message.id');
        $other = $this->postJson("/api/chat/conversations/{$public}/messages", ['body' => 'b'])->json('message.id');
        $private = $this->openChat($this->ayesha, 'private');
        $secret = $this->postJson("/api/chat/conversations/{$private}/messages", ['body' => 'c'])->json('message.id');

        $this->actingAs($this->omar->user)->deleteJson("/api/chat/messages/{$mine}")->assertForbidden();
        $this->actingAs($this->ayesha->user)->deleteJson("/api/chat/messages/{$mine}")->assertOk();
        // Teachers moderate their group chats, not a student's private words.
        $this->actingAs($this->teacher->user)->deleteJson("/api/chat/messages/{$other}")->assertOk();
        $this->deleteJson("/api/chat/messages/{$secret}")->assertForbidden();
        $this->getJson("/api/chat/conversations/{$public}/messages")->assertJsonCount(0, 'messages');
    }

    public function test_long_conversations_load_in_pages(): void
    {
        $id = $this->openChat($this->ayesha, 'private');
        foreach (range(1, 60) as $i) {
            ChatConversation::find($id)->messages()->create(['user_id' => $this->ayesha->user_id, 'body' => "m{$i}"]);
        }

        $page = $this->getJson("/api/chat/conversations/{$id}/messages")
            ->assertJsonCount(50, 'messages')->assertJsonPath('has_more', true)->assertJsonPath('messages.49.body', 'm60');
        $this->getJson("/api/chat/conversations/{$id}/messages?before=".$page->json('messages.0.id'))
            ->assertJsonCount(10, 'messages')->assertJsonPath('has_more', false)->assertJsonPath('messages.0.body', 'm1');
    }

    public function test_empty_messages_and_guests_are_rejected(): void
    {
        $id = $this->openChat($this->ayesha, 'private');
        $this->postJson("/api/chat/conversations/{$id}/messages", ['body' => '   '])->assertStatus(422);

        auth()->logout();
        $this->getJson('/api/chat/conversations')->assertUnauthorized();
        $this->get('/messages')->assertRedirect('/login');
        $this->actingAs($this->ayesha->user)->get('/messages')->assertRedirect('/live-classes');
    }

    public function test_only_students_in_the_batch_can_use_its_messages(): void
    {
        $group = $this->openChat($this->ayesha, 'public');
        $private = $this->openChat($this->ayesha, 'private');

        $outsider = $this->makeStudent('Zara', 'Iqbal');
        $this->actingAs($outsider->user)->postJson('/api/chat/conversations', ['batch_id' => $this->batch->id, 'type' => 'private'])->assertForbidden();
        $this->getJson("/api/chat/conversations/{$group}/messages")->assertForbidden();
        $this->postJson("/api/chat/conversations/{$group}/messages", ['body' => 'x'])->assertForbidden();
        $this->getJson('/api/chat/conversations')->assertJson(['batches' => []]);

        BatchEnrollment::where('student_id', $this->ayesha->id)->delete();
        $this->actingAs($this->ayesha->user)->getJson("/api/chat/conversations/{$private}/messages")->assertForbidden();
    }

    public function test_each_batch_has_its_own_chats(): void
    {
        $first = [$this->openChat($this->ayesha, 'public'), $this->openChat($this->ayesha, 'private')];

        $this->batch = Batch::create(['title' => 'Chemistry', 'teacher_id' => $this->teacher->id]);
        $this->enroll($this->ayesha, $this->batch);
        $second = [$this->openChat($this->ayesha, 'public'), $this->openChat($this->ayesha, 'private')];

        $this->assertCount(4, array_unique([...$first, ...$second]));
        $this->getJson('/api/chat/conversations')->assertJsonCount(2, 'batches');
    }

    public function test_a_new_teacher_takes_over_the_group_but_not_private_chats(): void
    {
        $group = $this->openChat($this->ayesha, 'public');
        $private = $this->openChat($this->ayesha, 'private');
        $this->postJson("/api/chat/conversations/{$private}/messages", ['body' => 'For Sir Bilal'])->assertCreated();

        $new = $this->makeTeacher('Miss Sana');
        $this->batch->update(['teacher_id' => $new->id]);

        $this->actingAs($new->user)->getJson("/api/chat/conversations/{$group}/messages")->assertOk()->assertJson(['can_send' => true]);
        $this->getJson("/api/chat/conversations/{$private}/messages")->assertForbidden();

        $this->actingAs($this->teacher->user)->getJson("/api/chat/conversations/{$group}/messages")->assertForbidden();
        $this->getJson('/api/chat/conversations')->assertJson(['batches' => []])->assertJsonPath('older.0.conversation_id', $private);
        $this->getJson("/api/chat/conversations/{$private}/messages")->assertOk()->assertJson(['can_send' => false]);
        $this->postJson("/api/chat/conversations/{$private}/messages", ['body' => 'x'])->assertForbidden();

        $this->assertNotSame($private, $this->openChat($this->ayesha, 'private'));
    }

    public function test_chats_from_before_batches_stay_readable_for_the_teacher_only(): void
    {
        $old = ChatConversation::create(['type' => 'private', 'room_key' => "private:{$this->teacher->id}:{$this->ayesha->id}", 'teacher_id' => $this->teacher->id, 'student_id' => $this->ayesha->id, 'last_message_at' => now()]);
        $old->messages()->create(['user_id' => $this->ayesha->user_id, 'body' => 'Old question']);

        $this->actingAs($this->teacher->user)->getJson('/api/chat/conversations')->assertJsonPath('older.0.name', 'Ayesha Khan');
        $this->getJson("/api/chat/conversations/{$old->id}/messages")->assertOk()->assertJson(['can_send' => false]);
        $this->actingAs($this->ayesha->user)->getJson("/api/chat/conversations/{$old->id}/messages")->assertForbidden();
    }
}
