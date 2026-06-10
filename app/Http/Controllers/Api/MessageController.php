<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use App\Models\Channel;
use App\Models\Message;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Services\SocketService;

class MessageController extends Controller
{
    use AuthorizesRequests;

    public function channelMessages(Request $request, Channel $channel)
    {
        $this->authorize('view', $channel);

        $perPage = $request->integer('per_page', 20);

        // Load messages (newest first)
        $messages = $channel->messages()
            ->latest()
            ->with('user:id,name,email,img')
            ->paginate($perPage);

        // ===== UPDATE last_read_message_id =====
        $latestMessageId = optional($messages->first())->id;

        if ($latestMessageId) {
            $channel->users()->updateExistingPivot(Auth::id(), [
                'last_read_message_id' => $latestMessageId,
                'last_read_at' => now(),
            ]);
        }

        return response()->json([
            'data' => $messages->items(),
            'pagination' => [
                'total' => $messages->total(),
                'per_page' => $messages->perPage(),
                'current_page' => $messages->currentPage(),
                'last_page' => $messages->lastPage(),
            ],
        ]);
    }

    public function directMessages(Request $request, User $recipient)
    {
        $userId = Auth::id();
        $perPage = $request->integer('per_page', 20);

        $messages = Message::where('messageable_type', User::class)
            ->where(function ($q) use ($userId, $recipient) {
                $q->where(fn ($q) =>
                        $q->where('user_id', $userId)
                          ->where('messageable_id', $recipient->id)
                    )
                  ->orWhere(fn ($q) =>
                        $q->where('user_id', $recipient->id)
                          ->where('messageable_id', $userId)
                    );
            })
            ->latest()
            ->with('user:id,name,email,img')
            ->paginate($perPage);

        // ===== MARK AS READ (DIRECT) =====
        Message::where('messageable_type', User::class)
            ->where('messageable_id', $userId)
            ->where('user_id', $recipient->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json([
            'data' => $messages->items(),
            'recipient' => $recipient->only('id', 'name', 'email'),
            'pagination' => [
                'total' => $messages->total(),
                'per_page' => $messages->perPage(),
                'current_page' => $messages->currentPage(),
                'last_page' => $messages->lastPage(),
            ],
        ]);
    }

    /**
     * STORE CHANNEL MESSAGE
     */
    public function storeChannelMessage(Request $request, Channel $channel, SocketService $socket)
    {
        $validated = $request->validate([
            'content' => 'required|string|min:1|max:5000',
            'attachments' => 'nullable|array',
            'attachments.*' => 'file|max:10240',
        ]);

        $attachments = [];
        if ($request->hasFile('attachments')) {
            foreach ($request->file('attachments') as $file) {
                $attachments[] = [
                    'name' => $file->getClientOriginalName(),
                    'path' => $file->store('messages', 'public'),
                    'size' => $file->getSize(),
                ];
            }
        }

        $message = Message::create([
            'user_id' => Auth::id(),
            'messageable_id' => $channel->id,
            'messageable_type' => Channel::class,
            'content' => $validated['content'],
            'attachments' => $attachments ?: null,
        ])->load('user:id,name,email');

        $socket->emit('channel.message.created', [
            'room' => 'ch-' . $channel->id,
            'message' => $message,
        ]);

        return response()->json([
            'message' => 'Message sent successfully',
            'data' => $message,
        ], 201);
    }

    public function storeDirectMessage(Request $request, User $recipient, SocketService $socket)
    {
        if (Auth::id() === $recipient->id) {
            return response()->json(['message' => 'Cannot send message to yourself'], 422);
        }

        $validated = $request->validate([
            'content' => 'required|string|min:1|max:5000',
            'attachments' => 'nullable|array',
            'attachments.*' => 'file|max:10240',
        ]);

        $attachments = [];
        if ($request->hasFile('attachments')) {
            foreach ($request->file('attachments') as $file) {
                $attachments[] = [
                    'name' => $file->getClientOriginalName(),
                    'path' => $file->store('messages', 'public'),
                    'size' => $file->getSize(),
                ];
            }
        }

        $message = Message::create([
            'user_id' => Auth::id(),
            'messageable_id' => $recipient->id,
            'messageable_type' => User::class,
            'content' => $validated['content'],
            'attachments' => $attachments ?: null,
        ])->load('user:id,name,email');

        $socket->emit('direct.message.created', [
            'room' => 'id-' . $recipient->id,
            'message' => $message,
        ]);

        return response()->json([
            'message' => 'Message sent successfully',
            'data' => $message,
        ], 201);
    }

    public function update(Request $request, Message $message, SocketService $socket)
    {
        abort_if(Auth::id() !== $message->user_id, 403);

        $validated = $request->validate([
            'content' => 'required|string|min:1|max:5000',
        ]);

        $message->update($validated);
        $message->load('user:id,name,email');

        $event = $message->messageable_type === Channel::class
            ? 'channel.message.updated'
            : 'direct.message.updated';

        $room = $message->messageable_type === Channel::class
            ? 'ch-' . $message->messageable_id
            : 'id-' . $message->messageable_id;

        $socket->emit($event, [
            'room' => $room,
            'payload' => $message,
        ]);

        return response()->json([
            'message' => 'Message updated successfully',
            'data' => $message,
        ]);
    }

    public function destroy(Message $message, SocketService $socket)
    {
        abort_if(Auth::id() !== $message->user_id, 403);

        $room = $message->messageable_type === Channel::class
            ? 'ch-' . $message->messageable_id
            : 'id-' . $message->messageable_id;

        $event = $message->messageable_type === Channel::class
            ? 'channel.message.deleted'
            : 'direct.message.deleted';

        $messageId = $message->id;
        $message->delete();

        $socket->emit($event, [
            'room' => $room,
            'payload' => ['id' => $messageId],
        ]);

        return response()->json(['message' => 'Message deleted successfully']);
    }
    public function notifications(Request $request)
    {
        $userId = Auth::id();

        /**
         * DIRECT MESSAGE UNREAD
         */
        $directMessages = Message::where('messageable_type', User::class)
            ->where('messageable_id', $userId)
            ->where('user_id', '!=', $userId)
            ->whereNull('read_at')
            ->with('user:id,name,email')
            ->latest()
            ->limit(50)
            ->get();

        /**
         * CHANNEL MESSAGE UNREAD
         */
        $channelUnreadMessages = Message::query()
            ->join('channel_user', function ($join) use ($userId) {
                $join->on('messages.messageable_id', '=', 'channel_user.channel_id')
                    ->where('channel_user.user_id', $userId);
            })
            ->where('messages.messageable_type', Channel::class)
            ->whereColumn(
                'messages.id',
                '>',
                \DB::raw('COALESCE(channel_user.last_read_message_id, 0)')
            )
            ->where('messages.user_id', '!=', $userId)
            ->with('user:id,name,email')
            ->select('messages.*')
            ->latest()
            ->limit(50)
            ->get();

        return response()->json([
            'direct_messages' => $directMessages,
            'channel_messages' => $channelUnreadMessages,
            'unread_dm_count' => $directMessages->count(),
            'unread_channel_count' => $channelUnreadMessages->count(),
        ]);
    }
    public function conversations()
    {
        $userId = Auth::id();

        /**
         * GET LAST MESSAGE PER CONTACT
         */
        $conversations = Message::where('messageable_type', User::class)
            ->where(fn ($q) =>
                $q->where('user_id', $userId)
                ->orWhere('messageable_id', $userId)
            )
            ->selectRaw('
                MAX(id) as last_message_id,
                CASE 
                    WHEN user_id = ? THEN messageable_id
                    ELSE user_id
                END as contact_id
            ', [$userId])
            ->groupBy('contact_id')
            ->orderByDesc('last_message_id')
            ->get();

        if ($conversations->isEmpty()) {
            return response()->json(['data' => []]);
        }

        $contactIds = $conversations->pluck('contact_id')->unique();
        $lastMessageIds = $conversations->pluck('last_message_id');

        /**
         * =========================
         * LOAD USERS
         * =========================
         */
        $users = User::whereIn('id', $contactIds)
            ->select('id', 'name', 'email')
            ->get()
            ->keyBy('id');

        /**
         * =========================
         * LOAD LAST MESSAGES
         * =========================
         */
        $lastMessages = Message::whereIn('id', $lastMessageIds)
            ->get()
            ->keyBy('id');

        /**
         * =========================
         * UNREAD COUNTS
         * =========================
         */
        $unreadCounts = Message::where('messageable_type', User::class)
            ->where('messageable_id', $userId)
            ->whereNull('read_at')
            ->selectRaw('user_id, COUNT(*) as total')
            ->groupBy('user_id')
            ->pluck('total', 'user_id');

        /**
         * =========================
         * BUILD RESPONSE
         * =========================
         */
        $data = $conversations->map(function ($conv) use ($users, $lastMessages, $unreadCounts) {
            $contact = $users->get($conv->contact_id);
            $lastMessage = $lastMessages->get($conv->last_message_id);

            return [
                'contact' => $contact,
                'last_message' => $lastMessage ? [
                    'id' => $lastMessage->id,
                    'content' => $lastMessage->content,
                    'sender_id' => $lastMessage->user_id,
                    'created_at' => $lastMessage->created_at,
                ] : null,
                'unread_count' => $unreadCounts[$conv->contact_id] ?? 0,
            ];
        });

        return response()->json([
            'data' => $data->values(),
        ]);
    }
}