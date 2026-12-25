<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Services\ChatService;
use Illuminate\Http\Request;

class ChatController extends Controller
{
    public function __construct(protected ChatService $chat) {}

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

        return response()->json(['batches' => $this->chat->studentList($user)]);
    }

    /** Student opens a batch's group chat, or their private chat with its teacher. */
    public function open(Request $request)
    {
        $data = $request->validate([
            'batch_id' => 'required|integer',
            'type' => 'required|in:public,private',
        ]);

        $user = $request->user();
        abort_unless($user->role?->slug === 'student' && $user->student, 403);

        $batch = Batch::findOrFail($data['batch_id']);
        abort_unless($this->chat->isEnrolled($user->student, $batch->id), 403, 'Enroll in this batch to use its messages.');

        return response()->json([
            'conversation_id' => $this->chat->open($batch, $data['type'], $user->student)->id,
        ]);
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
        abort_unless($this->chat->canSend($request->user(), $conversation), 403, 'This chat can only be read now.');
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
