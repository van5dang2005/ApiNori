<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Note;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use App\Services\SocketService;
use App\Notifications\NoteAssignedNotification;

class NoteController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request)
    {
        $this->authorize('viewAny', Note::class);

        $query = Note::with('user', 'customer', 'comments', 'assign_user')
            ->visibleFor(Auth::user());

        // Filter by content (search)
        if ($request->has('search') && !empty($request->search)) {
            $query->where('content', 'like', '%' . $request->search . '%');
        }

        // Filter by priority
        if ($request->has('priority') && !empty($request->priority)) {
            $query->where('priority', $request->priority);
        }

        $notes = $query->latest()->paginate($request->get('per_page', 10));
        return $notes;
        
    }

    public function show(Note $note)
    {
        $this->authorize('view', $note->customer);

        return $note->load('user', 'customer', 'comments', 'assign_user');
    }

    public function store(Request $request, Customer $customer, SocketService $socket)
    {
        $this->authorize('create', [Note::class, $customer]);
        $validated = $request->validate([
            'content' => 'nullable|string|min:1|max:10000',
            'category' => 'nullable|in:update,note,quick_note,task,alert',
            'log_type' => 'nullable|in:General,Document,Price,PO,Complaint',
            'priority' => 'nullable|in:low,medium,high,urgent',
            'status' => 'nullable|in:open,closed,resolved',
            'is_private' => 'nullable|boolean',
            'deadline' => 'nullable|date|after_or_equal:today',
            'assign_id' => 'nullable|exists:users,id', 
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
                    $path = $file->store('notes/' . now()->format('Y/m'), 'public');
                    $uploadedPaths[] = $path;
                    $attachments[] = [
                        'name' => $file->getClientOriginalName(),
                        'path' => $path,
                        'size' => $file->getSize(),
                        'type' => $file->getMimeType(),
                    ];
                }
            }

            $note = Note::create([
                'customer_id' => $customer->id,
                'content' => $validated['content'],
                'category' => $validated['category'] ?? 'note',
                'log_type' => $validated['log_type'] ?? 'General',
                'priority' => $validated['priority'] ?? 'medium',
                'status' => $validated['status'] ?? 'open',
                'is_private' => $validated['is_private'] ?? true,
                'deadline' => $validated['deadline'] ?? null,
                'assign_id' => $validated['assign_id'] ?? null,
                'attachments' => $attachments ?: null,
            ]);
            DB::commit();
            if(!empty($validated['assign_id'])){
                $note->assign_user->notify(new NoteAssignedNotification($note->load('user','customer','assign_user'), Auth::user()));
                // emit cho người nhận
                $socket->emit('assign.note.created', [
                    'room' => 'assign-id-' . $validated['assign_id'],
                    'sender' => Auth::user(),
                    'message' => $note->load('user', 'customer', 'assign_user'),
                ]);
            }
        } catch (\Throwable $e) {
            DB::rollBack();
            // rollback file
            foreach ($uploadedPaths as $path) {
                Storage::disk('public')->delete($path);
            }

            return response()->json([
                'message' => 'Failed to create note',
                'error' => $e->getMessage(),
            ], 500);
        }  
        return response()->json([
            'message' => 'Note created successfully',
            'data' => $note->load('user', 'customer'),
        ], 201);
    }

    public function update(Request $request, Note $note, SocketService $socket)
    {
        $this->authorize('update', $note);

        $oldAssignId  = $note->assign_id;

        $validated = $request->validate([
            'content'   => 'nullable|string|min:1|max:10000',
            'category'  => 'nullable|in:update,note,quick_note,task,alert',
            'log_type'  => 'nullable|in:General,Document,Price,PO,Complaint',
            'priority'  => 'nullable|in:low,medium,high,urgent',
            'status'    => 'nullable|in:open,closed,resolved',
            'deadline'  => 'nullable|date|after_or_equal:today',
            'assign_id' => 'nullable|exists:users,id',
            'is_private'=> 'nullable|boolean',
        ]);

        $note->update([
            'content'   => $validated['content'],
            'category'  => $validated['category']  ?? $note->category,
            'log_type'  => $validated['log_type']  ?? $note->log_type,
            'priority'  => $validated['priority']  ?? $note->priority,
            'status'    => $validated['status']    ?? $note->status,
            'is_private'=> $validated['is_private']?? $note->is_private,
            'deadline'  => $validated['deadline']  ?? $note->deadline,
            'assign_id' => $validated['assign_id'] ?? $note->assign_id,
        ]);

        // Load 1 lần duy nhất
        $note->loadMissing('user', 'customer', 'assign_user');

        // Re-assign
        if (!empty($validated['assign_id']) && $oldAssignId != $validated['assign_id']) {
            $oldUser = User::find($oldAssignId);
            if ($oldUser) {
                $oldUser->notifications()->where('data->note_id', $note->id)->delete();
            }
            // 2️⃣ Notify cho assignee mới
            if ($note->assign_user) {
                $note->assign_user->notify(
                    new NoteAssignedNotification($note, Auth::user())
                );
            }

            // 3️⃣ Emit realtime
            $socket->emit('assign.note.created', [
                'room'   => 'assign-id-' . $note->assign_id,
                'sender'=> Auth::user(),
                'message'=> $note,
            ]);
        }

        return response()->json([
            'message' => 'Note updated successfully',
            'data'    => $note,
        ]);
    }


    public function archive(Request $request, Note $note)
    {
        $this->authorize('archive', $note);

        $validated = $request->validate([
            'is_archived' => 'required|boolean',
        ]);
        $note->update(['is_archived' => $validated['is_archived']]);

        return response()->json([
            'message' => 'Note updated is archived successfully',
            'data' => $note,
        ]);
    }
    public function pin(Request $request, Note $note)
    {
        $this->authorize('pin', $note);

        $validated = $request->validate([
            'is_pinned' => 'required|boolean',
        ]);

        $note->update(['is_pinned' => $validated['is_pinned']]);

        return response()->json([
            'message' => 'Note updated is pinned successfully',
            'data' => $note,
        ]);
    }

    public function getByCustomer(Request $request, Customer $customer)
    {
        $this->authorize('view', $customer);

        $notes = Note::where('customer_id', $customer->id)->with('user', 'customer', 'comments', 'assign_user');

        if ($request->has('status')) {
            $notes->where('status', $request->status);
        }

        if ($request->has('priority')) {
            $notes->where('priority', $request->priority);
        }

        $notes = $notes->latest()->paginate($request->get('per_page', 20));
        
        if (Auth::check()) {
            $ids = $notes->pluck('id')->all();
            if (!empty($ids)) {
                Auth::user()
                    ->notifications()
                    ->whereIn('data->note_id', $ids)
                    ->delete();
            }
        }

        return $notes;
    }
}