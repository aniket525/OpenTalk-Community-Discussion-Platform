<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\ConversationMember;
use App\Models\Message;
use App\Models\User;
use App\Notifications\SocialInteractionNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MessagingService
{
    public function canMessage(User $sender, User $recipient): bool
    {
        if ($sender->id === $recipient->id || $sender->isSuspended()) {
            return false;
        }

        if ($recipient->isDeactivated() || $sender->isDeactivated()) {
            return false;
        }

        if ($recipient->hasBlocked($sender) || $sender->hasBlocked($recipient)) {
            return false;
        }

        $permission = $recipient->privacySettings?->message_permission ?? 'everyone';

        return match ($permission) {
            'nobody' => false,
            'followers' => $recipient->hasFollowed($sender) || $sender->hasFollowed($recipient),
            default => true,
        };
    }

    public function startOrGetConversation(User $sender, User $recipient): Conversation
    {
        if (! $this->canMessage($sender, $recipient)) {
            throw ValidationException::withMessages([
                'username' => 'This member does not accept messages from you.',
            ]);
        }

        return DB::transaction(function () use ($sender, $recipient): Conversation {
            $key = Conversation::directKeyFor($sender, $recipient);

            try {
                $conversation = Conversation::query()->firstOrCreate(
                    ['direct_key' => $key],
                    ['last_message_at' => now()]
                );
            } catch (UniqueConstraintViolationException) {
                $conversation = Conversation::query()->where('direct_key', $key)->firstOrFail();
            }

            foreach ([[$sender->id, now()], [$recipient->id, null]] as [$memberId, $readAt]) {
                try {
                    ConversationMember::query()->firstOrCreate(
                        ['conversation_id' => $conversation->id, 'user_id' => $memberId],
                        ['last_read_at' => $readAt]
                    );
                } catch (UniqueConstraintViolationException) {
                    // Concurrent member creation already succeeded.
                }
            }

            return $conversation;
        });
    }

    public function sendMessage(User $sender, Conversation $conversation, string $body): Message
    {
        return DB::transaction(function () use ($sender, $conversation, $body): Message {
            $lockedConversation = Conversation::query()
                ->whereKey($conversation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedConversation->memberships()->where('user_id', $sender->id)->exists()) {
                abort(403, 'You are not a participant in this conversation.');
            }

            $other = $lockedConversation->participants()->where('users.id', '!=', $sender->id)->first();
            if (! $other || ! $this->canMessage($sender, $other)) {
                throw ValidationException::withMessages([
                    'body' => 'You cannot send messages in this conversation.',
                ]);
            }

            $message = Message::create([
                'conversation_id' => $lockedConversation->id,
                'sender_id' => $sender->id,
                'body' => trim($body),
            ]);

            $lockedConversation->forceFill(['last_message_at' => now()])->save();

            $lockedConversation->memberships()
                ->where('user_id', $sender->id)
                ->update(['last_read_at' => now()]);

            $other->notify(new SocialInteractionNotification(
                'message',
                $sender->name,
                $sender->username,
                "New message from {$sender->name}",
                Str::limit($message->body, 120),
                route('messages.show', $lockedConversation),
                ['conversation_id' => $lockedConversation->id]
            ));

            return $message;
        });
    }

    public function markRead(User $viewer, Conversation $conversation): void
    {
        DB::transaction(function () use ($viewer, $conversation): void {
            $conversation->messages()
                ->where('sender_id', '!=', $viewer->id)
                ->whereNull('read_at')
                ->update(['read_at' => now()]);

            $conversation->memberships()
                ->where('user_id', $viewer->id)
                ->update(['last_read_at' => now()]);
        });
    }

    public function deleteMessage(User $actor, Message $message): void
    {
        if ((int) $message->sender_id !== (int) $actor->id) {
            abort(403, 'You can only delete your own messages.');
        }

        $message->delete();
    }
}
