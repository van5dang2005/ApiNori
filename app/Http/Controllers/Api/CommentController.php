<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Note;
use App\Models\Comment;
use App\Models\User;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use App\Notifications\CommentMentionNotification;
use App\Services\SocketService;

class CommentController extends Controller
{
    use AuthorizesRequests;

    public function show(Comment $comment)
    {
        $this->authorize('view', [Comment::class, $comment->note]);

        return $comment->load('user', 'note');
    }

    public function store(Request $request, Note $note, SocketService $socket)
    {
        $this->authorize('create', [Comment::class, $note]);
        $validated = $request->validate([
            'text' => 'required|string|min:1|max:10000',
            'mentionIds' => 'nullable|array',
            'mentionIds.*' => 'integer|exists:users,id',
            'parent_id' => ['nullable','integer',Rule::exists('comments', 'id')->where('note_id', $note->id)],
            'attachments' => 'nullable|array',
            'attachments.*' => 'file|max:1024', // 10MB
        ]);

        DB::beginTransaction();
        try {
            $uploadedPaths = [];
            // Handle file attachments
            $attachments = [];
            if ($request->hasFile('attachments')) {
                foreach ($request->file('attachments') as $file) {
                    $path = $file->store('comments/' . now()->format('Y/m'), 'public');
                    $uploadedPaths[] = $path;
                    $attachments[] = [
                        'name' => $file->getClientOriginalName(),
                        'path' => $path,
                        'size' => $file->getSize(),
                        'type' => $file->getMimeType(),
                    ];
                }
            }
            $comment = Comment::create([
                'note_id' => $note->id,
                'user_id' => Auth::id(),
                'text' => $validated['text'],
                'parent_id' => $validated['parent_id'] ?? null,
                'attachments' => $attachments ?: null,
            ]);
            DB::commit();
            if (!empty($validated['mentionIds'])) {
                $mentionedUsers = User::whereIn('id', $validated['mentionIds'])->get();
                foreach ($mentionedUsers as $user) {
                    $user->notify(new CommentMentionNotification($comment->load('user','note'), Auth::user()));
                    $socket->emit('comment.mention.created', [
                        'room' => 'mention-id-' . $user->id,
                        'sender' => Auth::user(),
                        'message' => $comment->load('user', 'note'),
                    ]);
                }
            }
        } catch (\Throwable $e) {
            DB::rollBack();
            // rollback file
            foreach ($uploadedPaths as $path) {
                Storage::disk('public')->delete($path);
            }

            return response()->json([
                'message' => 'Failed to create comment',
                'error' => $e->getMessage(),
            ], 500);
        }  
        return response()->json([
            'message' => 'Comment created successfully',
            'data' => $comment->load('user'),
        ], 201);
    }
}