<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\MessagingService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class MessageController extends Controller
{
    public function __construct(private readonly MessagingService $messaging) {}

    public function index(Request $request): View
    {
        $viewer = $request->user();

        $conversations = $viewer->conversations()
            ->with(['participants.profile'])
            ->withCount([
                'messages as unread_count' => fn ($q) => $q
                    ->where('sender_id', '!=', $viewer->id)
                    ->whereNull('read_at'),
            ])
            ->orderByDesc('conversations.last_message_at')
            ->paginate(20);

        return view('messages.index', [
            'conversations' => $conversations,
            'viewer' => $viewer,
        ]);
    }

    public function start(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'username' => ['required', 'string', 'max:32'],
        ]);

        $handle = Str::lower(ltrim(trim($validated['username']), '@'));
        $recipient = User::query()->where('username', $handle)->first();

        if (! $recipient) {
            return back()->withErrors(['username' => 'No user found with that username.']);
        }

        $conversation = $this->messaging->startOrGetConversation($request->user(), $recipient);

        return redirect()->route('messages.show', $conversation);
    }

    public function show(Request $request, Conversation $conversation): View
    {
        $viewer = $request->user();

        abort_unless(
            $conversation->memberships()->where('user_id', $viewer->id)->exists(),
            403,
            'You cannot access this conversation.'
        );

        $this->messaging->markRead($viewer, $conversation);

        $conversation->load('participants.profile');
        $otherUser = $conversation->otherParticipant($viewer);

        $messages = $conversation->messages()
            ->with('sender.profile')
            ->reorder('created_at', 'asc')
            ->paginate(40);

        return view('messages.show', [
            'conversation' => $conversation,
            'otherUser' => $otherUser,
            'messages' => $messages,
            'canMessage' => $otherUser ? $this->messaging->canMessage($viewer, $otherUser) : false,
        ]);
    }

    public function store(Request $request, Conversation $conversation): RedirectResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'min:1', 'max:2000'],
        ]);

        $this->messaging->sendMessage($request->user(), $conversation, $validated['body']);

        return redirect()->route('messages.show', $conversation);
    }

    public function destroy(Request $request, Message $message): RedirectResponse
    {
        $conversationId = $message->conversation_id;
        $this->messaging->deleteMessage($request->user(), $message);

        return redirect()->route('messages.show', $conversationId)->with('status', 'Message deleted.');
    }
}
