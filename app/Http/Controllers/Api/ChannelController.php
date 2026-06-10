<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Channel;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ChannelController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request)
    {
        $this->authorize('viewAny', Channel::class);

        return Channel::visibleFor(Auth::user())
            ->with('users:id')
            ->latest()
            ->paginate();
    }

    public function show(Channel $channel)
    {
        $this->authorize('view', $channel);

        return $channel->load('users');
    }

    public function store(Request $request)
    {
        $this->authorize('create', Channel::class);

        $validated = $request->validate([
            'name'        => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:255'],
            'type'        => ['nullable', 'in:general,urgent,support'],
            'is_private'    => ['nullable', 'boolean'],
            'user_ids'    => ['sometimes', 'array'],
            'user_ids.*'  => ['exists:users,id'],
        ]);

        $channel = Channel::create($validated);

        // Gán users nếu có
        if (!empty($validated['user_ids'])) {
            $channel->users()->syncWithoutDetaching($validated['user_ids']);
        }

        return $channel->load('users');
    }

    public function update(Request $request, Channel $channel)
    {
        $this->authorize('update', $channel);

        $validated = $request->validate([
            'name'        => ['sometimes', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'type'        => ['sometimes', 'in:general,urgent,support'],
            'is_private'    => ['nullable', 'boolean'],
            'user_ids'    => ['sometimes', 'array'],
            'user_ids.*'  => ['exists:users,id'],
        ]);

        $channel->update($validated);

        // 🔥 Cập nhật users
        if (array_key_exists('user_ids', $validated)) {
            $userIds = $validated['user_ids'];

            // 🔥 bắt buộc giữ creator
            $creatorId = $channel->user_id;
            $userIds[] = $creatorId;

            $channel->users()->sync(array_unique($userIds));
        }

        return $channel->load('users');
    }

    public function destroy(Channel $channel)
    {
        $this->authorize('delete', $channel);

        // Xóa các messages liên quan
        $channel->messages()->delete();

        // Detach tất cả users khỏi channel
        $channel->users()->detach();

        // Xóa channel
        $channel->delete();

        return response()->json([
            'success' => true,
            'message' => 'Channel deleted successfully'
        ], 200);
    }
}