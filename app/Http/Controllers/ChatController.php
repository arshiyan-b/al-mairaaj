<?php

namespace App\Http\Controllers;

use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\Teacher;
use App\Services\ChatService;
use Illuminate\Http\Request;

class ChatController extends Controller
{
    public function __construct(protected ChatService $chat) {}

    public function studentPage()
    {
        return view('student.chat.index');
    }

    public function teacherPage()
    {
        return view('teacher.chat');
    }

    public function index(Request $request)
    {
        $user = $request->user();

        if ($user->role?->slug === 'teacher' && $user->teacher) {
            return response()->json($this->chat->teacherList($user));
        }

        abort_unless($user->role?->slug === 'student' && $user->student, 403);

        return response()->json(['teachers' => $this->chat->studentList($user)]);
    }

    /** Student opens a teacher's public room or their own private chat. */
    public function open(Request $request)
    {
        $data = $request->validate([
            'teacher_id' => 'required|integer',
            'type' => 'required|in:public,private',
        ]);

        $user = $request->user();
        abort_unless($user->role?->slug === 'student' && $user->student, 403);

        $teacher = Teacher::whereNotNull('user_id')->findOrFail($data['teacher_id']);
        $conversation = $this->chat->open($teacher, $data['type'], $user->student);

        return response()->json(['conversation_id' => $conversation->id]);
    }

    public function messages(Request $request, ChatConversation $conversation)
    {
        $this->authorizeAccess($request, $conversation);
        $data = $request->validate(['before' => 'nullable|integer|min:1']);

        $page = $this->chat->messages($request->user(), $conversation, $data['before'] ?? null);

        // Reading the newest page is what marks a conversation as read.
        if (empty($data['before'])) {
            $this->chat->markRead($request->user(), $conversation, $page['messages']->last()['id'] ?? 0);
        }

        return response()->json($page);
    }

    public function send(Request $request, ChatConversation $conversation)
    {
        $this->authorizeAccess($request, $conversation);
        $data = $request->validate(['body' => 'required|string|max:2000']);

        $message = $this->chat->send($request->user(), $conversation, $data['body']);

        return response()->json(['message' => $this->chat->present($message, $request->user())], 201);
    }

    public function destroy(Request $request, ChatMessage $message)
    {
        $this->authorizeAccess($request, $message->conversation);
        abort_unless($this->chat->canDelete($request->user(), $message), 403);

        $message->delete();

        return response()->json(['status' => 'success']);
    }

    public function unread(Request $request)
    {
        return response()->json(['unread' => $this->chat->unreadTotal($request->user())]);
    }

    private function authorizeAccess(Request $request, ChatConversation $conversation): void
    {
        abort_unless($this->chat->canAccess($request->user(), $conversation), 403);
    }
}
