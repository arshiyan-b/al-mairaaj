<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\ChatRead;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ChatService
{
    public const PAGE_SIZE = 50;

    public function __construct(private BatchEnrollmentService $enrollments) {}

    /** The batch's group chat, or $student's private chat with its teacher. */
    public function open(Batch $batch, string $type, ?Student $student = null): ChatConversation
    {
        $group = $type === ChatConversation::PUBLIC;

        return ChatConversation::firstOrCreate(
            ['room_key' => $group ? "batch:{$batch->id}" : "batch:{$batch->id}:{$batch->teacher_id}:{$student->id}"],
            [
                'type' => $type,
                'batch_id' => $batch->id,
                'teacher_id' => $batch->teacher_id,
                'student_id' => $group ? null : $student->id,
            ]
        );
    }

    /**
     * A group chat is for the batch's enrolled students and its teacher; a
     * private one only for its own student and teacher.
     */
    public function canAccess(User $user, ChatConversation $conversation): bool
    {
        return match ($user->role?->slug) {
            'teacher' => $user->teacher && $user->teacher->id === $this->teacherIdOf($conversation),
            'student' => $user->student
                && $conversation->batch_id
                && ($conversation->isPublic() || $user->student->id === $conversation->student_id)
                && $this->isEnrolled($user->student, $conversation->batch_id),
            default => false,
        };
    }

    /** Old chats, and chats with a teacher who has left the batch or is inactive, can only be read. */
    public function canSend(User $user, ChatConversation $conversation): bool
    {
        $batch = $conversation->batch;

        return $batch
            && $batch->teacher?->isActive()
            && $batch->teacher_id === $this->teacherIdOf($conversation)
            && $this->canAccess($user, $conversation);
    }

    public function isEnrolled(Student $student, int $batchId): bool
    {
        return $this->enrollments->isStudentEnrolled($student->id, $batchId);
    }

    /** A group chat moves along when a batch gets a new teacher; private chats don't. */
    private function teacherIdOf(ChatConversation $conversation): ?int
    {
        return $conversation->isPublic() && $conversation->batch
            ? $conversation->batch->teacher_id
            : $conversation->teacher_id;
    }

    /** People can remove their own messages; teachers moderate their group chats. */
    public function canDelete(User $user, ChatMessage $message): bool
    {
        return $message->user_id === $user->id
            || ($user->role?->slug === 'teacher' && $message->conversation->isPublic());
    }

    /** One entry per batch the student is in, with its group chat and their private chat. */
    public function studentList(User $user): Collection
    {
        $batches = Batch::with(['teacher.profile', 'teacher.application.teacherDocs'])
            ->whereHas('enrollments', fn ($q) => $q->where('student_id', $user->student->id))
            ->orderByDesc('start_date')
            ->get();

        $conversations = $this->conversationsFor($user)->with('latestMessage')->get();
        $unread = $this->unreadCounts($user, $conversations);

        return $batches->map(function (Batch $batch) use ($conversations, $unread, $user) {
            $mine = $conversations->where('batch_id', $batch->id);
            $teacher = $batch->teacher;

            return [
                'batch_id' => $batch->id,
                'title' => $batch->title,
                'teacher' => $teacher?->name,
                'picture_url' => $teacher?->profile?->picture_url ?? $teacher?->picture_url,
                'group' => $this->summary($mine->firstWhere('type', ChatConversation::PUBLIC), $unread, $user),
                'private' => $this->summary(
                    $mine->where('type', ChatConversation::PRIVATE)->firstWhere('teacher_id', $batch->teacher_id), $unread, $user
                ),
            ];
        })->values();
    }

    /** The teacher's batches with their chats, then older chats that can only be read. */
    public function teacherList(User $user): array
    {
        $batches = $user->teacher->batches()->orderByDesc('start_date')->get();

        $existing = ChatConversation::where('type', ChatConversation::PUBLIC)->whereIn('batch_id', $batches->modelKeys())->pluck('batch_id');
        $batches->whereNotIn('id', $existing)->each(fn ($batch) => $this->open($batch, ChatConversation::PUBLIC));

        $conversations = $this->conversationsFor($user)->with(['latestMessage', 'student'])->orderByDesc('last_message_at')->get();
        $unread = $this->unreadCounts($user, $conversations);

        // A chat a student opened but never wrote in isn't worth showing.
        $private = fn ($chats) => $chats
            ->filter(fn ($c) => ! $c->isPublic() && $c->last_message_at && $c->student)
            ->map(fn ($c) => $this->summary($c, $unread, $user) + ['name' => $c->student->full_name])
            ->values();

        $current = $conversations->whereIn('batch_id', $batches->modelKeys());

        return [
            'batches' => $batches->map(fn ($batch) => [
                'batch_id' => $batch->id,
                'title' => $batch->title,
                'group' => $this->summary($current->where('batch_id', $batch->id)->firstWhere('type', ChatConversation::PUBLIC), $unread, $user),
                'private' => $private($current->where('batch_id', $batch->id)),
            ])->values(),
            'older' => $private($conversations->diff($current)),
        ];
    }

    /**
     * Newest page of messages, or the page before $beforeId, oldest first.
     */
    public function messages(User $user, ChatConversation $conversation, ?int $beforeId = null): array
    {
        $messages = $conversation->messages()
            ->with(['sender.role', 'sender.student'])
            ->when($beforeId, fn ($q) => $q->where('id', '<', $beforeId))
            ->orderByDesc('id')
            ->limit(self::PAGE_SIZE + 1)
            ->get();

        return [
            'has_more' => $messages->count() > self::PAGE_SIZE,
            'can_send' => $this->canSend($user, $conversation),
            'messages' => $messages->take(self::PAGE_SIZE)->reverse()->values()
                ->map(fn ($message) => $this->present($message->setRelation('conversation', $conversation), $user)),
        ];
    }

    public function send(User $user, ChatConversation $conversation, string $body): ChatMessage
    {
        return DB::transaction(function () use ($user, $conversation, $body) {
            $message = $conversation->messages()->create([
                'user_id' => $user->id,
                'body' => $body,
            ]);

            $conversation->update(['last_message_at' => $message->created_at]);
            $this->markRead($user, $conversation, $message->id);

            return $message->setRelation('conversation', $conversation);
        });
    }

    public function markRead(User $user, ChatConversation $conversation, int $messageId): void
    {
        $read = ChatRead::firstOrCreate(
            ['conversation_id' => $conversation->id, 'user_id' => $user->id],
            ['last_read_message_id' => 0]
        );

        if ($messageId > $read->last_read_message_id) {
            $read->update(['last_read_message_id' => $messageId]);
        }
    }

    /** Unread messages per batch, keyed by batch id. */
    public function unreadByBatch(User $user): Collection
    {
        $conversations = $this->conversationsFor($user)->whereNotNull('batch_id')->get(['id', 'batch_id']);
        $unread = $this->unreadCounts($user, $conversations);

        return $conversations->groupBy('batch_id')->map(fn ($chats) => $chats->sum(fn ($c) => $unread[$c->id] ?? 0));
    }

    public function unreadTotal(User $user): int
    {
        return $this->unreadCounts($user, $this->conversationsFor($user)->get())->sum();
    }

    /** Every conversation this person can open. */
    private function conversationsFor(User $user): Builder
    {
        $query = ChatConversation::query();

        if ($user->role?->slug === 'teacher' && $user->teacher) {
            $id = $user->teacher->id;

            return $query->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('type', ChatConversation::PRIVATE)->where('teacher_id', $id))
                ->orWhere(fn ($q) => $q->where('type', ChatConversation::PUBLIC)->whereHas('batch', fn ($q) => $q->where('teacher_id', $id))));
        }

        if ($user->role?->slug === 'student' && $user->student) {
            $id = $user->student->id;

            return $query
                ->whereHas('batch.enrollments', fn ($q) => $q->where('student_id', $id))
                ->where(fn ($q) => $q->where('type', ChatConversation::PUBLIC)->orWhere('student_id', $id));
        }

        return $query->whereRaw('1 = 0');
    }

    public function present(ChatMessage $message, User $viewer): array
    {
        $isTeacher = $message->sender?->role?->slug === 'teacher';

        return [
            'id' => $message->id,
            'body' => $message->body,
            'sent_at' => $message->created_at->toIso8601String(),
            'sender' => $this->senderName($message, $viewer),
            'is_teacher' => $isTeacher,
            'is_mine' => $message->user_id === $viewer->id,
            'can_delete' => $this->canDelete($viewer, $message),
        ];
    }

    /**
     * Students see each other as "Ayesha K." in group chats - many are
     * minors, so full names are only shown to the teacher.
     */
    private function senderName(ChatMessage $message, User $viewer): string
    {
        $sender = $message->sender;

        if (! $sender) {
            return 'Deleted user';
        }

        if ($sender->role?->slug !== 'student' || $viewer->role?->slug === 'teacher' || $sender->id === $viewer->id) {
            return $sender->name;
        }

        return self::shortName($sender->student?->first_name ?? $sender->name, $sender->student?->last_name);
    }

    public static function shortName(?string $first, ?string $last): string
    {
        $first = Str::before(trim((string) $first), ' ') ?: 'Student';
        $initial = Str::upper(Str::substr(trim((string) $last), 0, 1));

        return $initial ? "{$first} {$initial}." : $first;
    }

    private function summary(?ChatConversation $conversation, Collection $unread, User $viewer): ?array
    {
        if (! $conversation) {
            return null;
        }

        $last = $conversation->latestMessage;

        return [
            'conversation_id' => $conversation->id,
            'unread' => (int) ($unread[$conversation->id] ?? 0),
            'last_message' => $last ? Str::limit($last->body, 80) : null,
            'last_message_mine' => $last?->user_id === $viewer->id,
            'last_message_at' => $last?->created_at?->toIso8601String(),
        ];
    }

    /** Unread messages from other people, keyed by conversation id. */
    private function unreadCounts(User $user, Collection $conversations): Collection
    {
        return ChatMessage::query()
            ->leftJoin('chat_reads', fn ($join) => $join
                ->on('chat_reads.conversation_id', '=', 'chat_messages.conversation_id')
                ->where('chat_reads.user_id', $user->id))
            ->whereIn('chat_messages.conversation_id', $conversations->modelKeys())
            ->where('chat_messages.user_id', '!=', $user->id)
            ->whereRaw('chat_messages.id > COALESCE(chat_reads.last_read_message_id, 0)')
            ->groupBy('chat_messages.conversation_id')
            ->selectRaw('chat_messages.conversation_id as cid, COUNT(*) as total')
            ->pluck('total', 'cid');
    }
}
