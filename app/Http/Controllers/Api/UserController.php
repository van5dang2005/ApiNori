<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Illuminate\Support\Facades\Auth;
use Illuminate\Notifications\DatabaseNotification;
use App\Models\Note;
use Illuminate\Support\Facades\Storage; // Add this import at the top if not already present

class UserController extends Controller
{
   public function index(Request $request)
    {
        $currentUser = $request->user();
        $currentUserId = $currentUser->id;
        $requestedIds = $request->get('ids', []); 
        $requestedIds = is_array($requestedIds) ? $requestedIds : explode(',', $requestedIds);
        $search = $request->query('search'); // text từ react

        $query = User::query()
            ->where('id', '!=', $currentUserId)
            ->whereDoesntHave('roles', function ($q) {
                $q->where('name', 'supervisor');
            });

        // 🔍 filter theo text
        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%");
            });
        }
        if (!empty($requestedIds)) {
            if (!empty($requestedIds)) {
                $query->where(function ($q) use ($requestedIds) {
                    $q->whereIn('id', $requestedIds)
                      ->orWhereHas('roles', function ($q2) {
                          $q2->where('name', 'manager');
                      });
                });
            }
        }  
        else{
            if ($request->has('is_sale') && $request->boolean('is_sale') === false) {
                $query->whereDoesntHave('roles', fn($q) => $q->where('name', 'sale'));
            }

            if ($request->has('is_viewer') && $request->boolean('is_viewer') === false) {
                $query->whereDoesntHave('roles', fn($q) => $q->where('name', 'viewer'));
            }

            if ($request->has('is_logistics') && $request->boolean('is_logistics') === false) {
                $query->whereDoesntHave('roles', fn($q) => $q->where('name', 'logistics'));
            }
        }
        
        
        $users = $query->with('roles')->get();

        return response()->json([
            'users' => $users,
        ]);
    }
    public function store(Request $request)
    {
        $request->validate([
            'name' => ['required', 'string'],
            'email' => ['required', 'email', 'unique:users'],
            'role' => ['required', 'string', 'in:sale,viewer,onboard,logistics,document'],
        ]);

        $roleRequest = $request->role;

        // Create user
        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make('123456'),
        ]);

        // Get role from database and assign to user
        $role = Role::where('name', $roleRequest)->first();
        
        if ($role) {
            $user->assignRole($role);
        }

        $token = $user->createToken('api-token')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => $user->load('roles'),
        ]);
    }
    public function update_role(Request $request)
    {
        $request->validate([
            'email' => ['required', 'email', 'exists:users,email'],
            'role' => ['required', 'string', 'in:sale,viewer,onboard,logistics,document'],
        ]);

        $roleRequest = $request->role;

        $user = User::where('email', $request->email)->firstOrFail();
        if($user->hasRole(['supervisor', 'manager'])){
            return response()->json([
                'message' => 'Cannot change role of a supervisor and manager',
            ], 403);
        }
        // Remove all roles + assign new role
        $user->syncRoles([$request->role]); 

        return response()->json([
            'message' => 'Role updated successfully',
            'user' => $user->load('roles'),
        ]);
    }
    /**
     * Update role manager (Supervisor only)
     *
     * @authenticated
     * @group User Management
     */
    public function update_role_manager(Request $request)
    {
        $request->validate([
            'email' => ['required', 'email', 'exists:users,email'],
            'role' => ['required', 'string', 'not_in:supervisor'],
        ]);

        $roleRequest = $request->role;

        $user = User::where('email', $request->email)->firstOrFail();

        // Remove all roles + assign new role
        $user->syncRoles([$request->role]); 

        return response()->json([
            'message' => 'Role updated successfully',
            'user' => $user->load('roles'),
        ]);
    }
     /**
     * Create Manager (Supervisor only)
     *
     * @authenticated
     * @group User Management
     */
    public function store_manager(Request $request)
    {
        $request->validate([
            'name' => ['required', 'string'],
            'email' => ['required', 'email', 'unique:users'],
        ]);
        // Create user
        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make('123456'),
        ]);
        // Assign manager role to user
        $role = Role::where('name', 'manager')->first();
        if ($role) {
            $user->assignRole($role);
        }

        $token = $user->createToken('api-token')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => $user->load('roles'),
        ]);
    }
    /**
     * Update archived status (Supervisor only)
     *
     * @authenticated
     * @group User Management
     */
    public function update_archived(Request $request, User $user)
    {
        $validated = $request->validate([
            'is_archived' => ['required', 'boolean'],
        ]);

        $user->update($validated);

        $user->syncRoles('onboard'); 

        return response()->json([
            'message' => 'User archived status updated successfully',
            'user' => $user->load('roles'),
        ]);
    }
    /**
     * config
     *
     * @authenticated
     * @group User Management
     */
    public function config(Request $request, User $user)
    {
        if (Auth::id() !== $user->id) {
            return response()->json([
                'message' => 'Unauthorized',
            ], 403);
        }
        $validated = $request->validate([
            'name' => ['required', 'string'],
            'img' => ['nullable', 'file', 'image', 'max:2048'], // Accept image files up to 2MB
        ]);

        $data = ['name' => $validated['name']];

        if ($request->hasFile('img')) {
            $oldImg = $user->getRawOriginal('img');
            if ($oldImg && Storage::disk('public')->exists($oldImg)) {
                Storage::disk('public')->delete($oldImg);
            }

            $path = $request->file('img')->store("user_images/{$user->id}", 'public');
            $data['img'] = $path;
        }

        $user->update($data);

        return response()->json([
            'message' => 'User config updated successfully',
            'user' => $user,
        ]);
    }
    /**
     * Delete a specific notification
     *
     * @authenticated
     * @group User Management
     */
    public function markNotificationAsRead(Request $request)
    {
        $request->validate([
            'type' => 'required|in:mention,assignment',
            'target_id' => 'required', 
        ]);

        $type = $request->type;
        $rawId = $request->target_id;
        $user = $request->user();

        // 1. Tách chuỗi để lấy ID thực tế
        $parts = explode('-', $rawId);
        $targetId = end($parts);
        
        // Khởi tạo query (Lưu ý: dùng notifications() thay vì unreadNotifications() 
        // để đảm bảo tìm thấy cả thông báo đã đọc nếu cần xóa)
        $query = $user->notifications();

        if ($type === 'mention') {
            $query->where('data->comment_id', $targetId);
        } elseif ($type === 'assignment') {
            $query->where('data->note_id', $targetId);
        }

        $notification = $query->first();

        if ($notification) {
            // Thay đổi từ markAsRead() sang delete()
            $notification->delete(); 
            
            return response()->json([
                'status' => 'success',
                'message' => "Notification for {$type} has been deleted."
            ]);
        }

        return response()->json([
            'status' => 'error',
            'message' => 'Notification not found.'
        ], 404);
    }

    /**
     * Delete all notifications
     *
     * @authenticated
     * @group User Management
     */
    public function markAllAsRead(Request $request)
    {
        // Xóa sạch toàn bộ thông báo của user
        $request->user()->notifications()->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'All notifications have been deleted',
        ]);
    }
    /**
     * Report all info dashboard 
     *
     * @authenticated
     * @group User Management
     */
    public function report(Request $request, User $user)
    {
        $totalNotes = Note::where('user_id', $user->id)->count();
        $totalNotesActivity = Note::with('user', 'customer', 'comments', 'assign_user')
            ->where('user_id', $user->id)
            ->latest()
            ->paginate($request->get('per_page', 10));

        $totalNotesPinnedQuery = Note::where('user_id', $user->id)
            ->where('is_pinned', true);

        $totalNotesUrgent = Note::where('user_id', $user->id)
            ->where('priority', 'urgent')
            ->count();

        $notesDeadlineQuery = Note::where('user_id', $user->id)
            ->whereNotNull('deadline')
            ->where('deadline', '>', now())
            ->orderBy('deadline', 'asc');

        $reportData = [
            'total_notes' => $totalNotes,
            'total_notes_activity' => $totalNotesActivity,
            'total_notes_urgent' => $totalNotesUrgent,
            'total_notes_pinned' => [
                'count' => $totalNotesPinnedQuery->count(),
                'details' => $totalNotesPinnedQuery->paginate($request->get('per_page', 4)),
            ],
            'notes_with_deadline' => [
                'count' => $notesDeadlineQuery->count(),
                'details' => $notesDeadlineQuery->paginate($request->get('per_page', 10)),
            ],
        ];

        return response()->json([
            'status' => 'success',
            'data' => $reportData,
        ]);
    }
    
}