<?php

namespace Tests\Feature;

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

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSchema();
        $this->teacher = $this->makeTeacher();
        $this->ayesha = $this->makeStudent('Ayesha', 'Khan');
        $this->omar = $this->makeStudent('Omar', 'Ali');
    }

    private function openChat(Student $student, string $type): int
    {
        return $this->actingAs($student->user)
            ->postJson('/api/chat/conversations', ['teacher_id' => $this->teacher->id, 'type' => $type])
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

    public function test_public_room_is_shared_and_hides_full_names_from_students(): void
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
        $this->getJson('/api/chat/conversations')->assertJsonPath('private.0.unread', 2)->assertJsonPath('private.0.name', 'Ayesha Khan');
        $this->getJson("/api/chat/conversations/{$private}/messages");
        $this->getJson('/api/chat/unread')->assertJson(['unread' => 0]);

        // Public posts don't nag students who never joined that room.
        $public = $this->getJson('/api/chat/conversations')->json('public.conversation_id');
        $this->postJson("/api/chat/conversations/{$public}/messages", ['body' => 'Welcome'])->assertCreated();
        $this->actingAs($this->omar->user)->getJson('/api/chat/unread')->assertJson(['unread' => 0]);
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
        // Teachers moderate their public room, not a student's private words.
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
    }
}
