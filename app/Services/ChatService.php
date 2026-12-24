<?php

namespace App\Services;

use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\ChatRead;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ChatService
{
    public const PAGE_SIZE = 50;

    public function open(Teacher $teacher, string $type, ?Student $student = null): ChatConversation
    {
        $public = $type === ChatConversation::PUBLIC;

        return ChatConversation::firstOrCreate(
            ['room_key' => $public ? "public:{$teacher->id}" : "private:{$teacher->id}:{$student->id}"],
            [
                'type' => $type,
                'teacher_id' => $teacher->id,
                'student_id' => $public ? null : $student->id,
            ]
        );
    }

    /**
     * Public rooms are open to every student; a private conversation only to
     * its own student. A teacher sees only their own rooms.
     */
    public function canAccess(User $user, ChatConversation $conversation): bool
    {
        return match ($user->role?->slug) {
            'teacher' => $user->teacher && $user->teacher->id === $conversation->teacher_id,
            'student' => $user->student
                && ($conversation->isPublic() || $user->student->id === $conversation->student_id),
            default => false,
        };
    }

    /** People can remove their own messages; teachers moderate their public room. */
    public function canDelete(User $user, ChatMessage $message): bool
    {
        return $message->user_id === $user->id
            || ($user->role?->slug === 'teacher' && $message->conversation->isPublic());
    }

    /** One entry per teacher, with their public room and the student's private chat. */
    public function studentList(User $user): Collection
    {
        $teachers = Teacher::with(['profile', 'application.teacherDocs', 'allowed_classes'])
            ->whereNotNull('user_id')
            ->orderBy('name')
            ->get();

        $conversations = ChatConversation::with('latestMessage.sender.role')
            ->where(fn ($q) => $q->where('type', ChatConversation::PUBLIC)
                ->orWhere('student_id', $user->student->id))
            ->get();

        $unread = $this->unreadCounts($user, $conversations);

        return $teachers->map(function (Teacher $teacher) use ($conversations, $unread, $user) {
            $mine = $conversations->where('teacher_id', $teacher->id);

            return [
                'teacher_id' => $teacher->id,
                'name' => $teacher->name,
                'picture_url' => $teacher->profile?->picture_url ?? $teacher->picture_url,
                'subjects' => $teacher->allowed_classes
                    ->flatMap(fn ($class) => $class->curriculum_subjects->pluck('name'))
                    ->unique()->take(3)->values(),
                'public' => $this->summary($mine->firstWhere('type', ChatConversation::PUBLIC), $unread, $user),
                'private' => $this->summary($mine->firstWhere('type', ChatConversation::PRIVATE), $unread, $user),
            ];
        })->values();
    }

    public function teacherList(User $user): array
    {
        $public = $this->open($user->teacher, ChatConversation::PUBLIC);

        $conversations = ChatConversation::with(['latestMessage.sender.role', 'student'])
            ->where('teacher_id', $user->teacher->id)
            ->orderByDesc('last_message_at')
            ->get();

        $unread = $this->unreadCounts($user, $conversations);

        return [
            'public' => $this->summary($conversations->firstWhere('id', $public->id), $unread, $user),
            // A chat a student opened but never wrote in isn't worth showing.
            'private' => $conversations
                ->filter(fn ($c) => ! $c->isPublic() && $c->last_message_at && $c->student)
                ->map(fn ($c) => $this->summary($c, $unread, $user) + ['name' => $c->student->full_name])
                ->values(),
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

    public function unreadTotal(User $user): int
    {
        $conversations = ChatConversation::query();

        if ($user->role?->slug === 'teacher' && $user->teacher) {
            $conversations->where('teacher_id', $user->teacher->id);
        } elseif ($user->role?->slug === 'student' && $user->student) {
            $conversations->where(fn ($q) => $q->where('type', ChatConversation::PUBLIC)
                ->orWhere('student_id', $user->student->id));
        } else {
            return 0;
        }

        return $this->unreadCounts($user, $conversations->get())->sum();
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
     * Students see each other as "Ayesha K." in public rooms - many are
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

    /**
     * Unread messages from other people, keyed by conversation id. A public
     * room only counts for a student once they have opened it, so they aren't
     * greeted with a badge for rooms they never joined.
     */
    private function unreadCounts(User $user, Collection $conversations): Collection
    {
        $reads = ChatRead::where('user_id', $user->id)->pluck('last_read_message_id', 'conversation_id');
        $isStudent = $user->role?->slug === 'student';

        $ids = $conversations
            ->reject(fn ($c) => $isStudent && $c->isPublic() && ! $reads->has($c->id))
            ->pluck('id');

        return ChatMessage::query()
            ->leftJoin('chat_reads', fn ($join) => $join
                ->on('chat_reads.conversation_id', '=', 'chat_messages.conversation_id')
                ->where('chat_reads.user_id', $user->id))
            ->whereIn('chat_messages.conversation_id', $ids)
            ->where('chat_messages.user_id', '!=', $user->id)
            ->whereRaw('chat_messages.id > COALESCE(chat_reads.last_read_message_id, 0)')
            ->groupBy('chat_messages.conversation_id')
            ->selectRaw('chat_messages.conversation_id as cid, COUNT(*) as total')
            ->pluck('total', 'cid');
    }
}
