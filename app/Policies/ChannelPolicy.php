<?php

namespace App\Policies;

use App\Models\Channel;
use App\Models\User;

class ChannelPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Channel $channel): bool
    {
        if (!$channel->is_private) {
            return true;
        }
       return $channel->users()
        ->where('users.id', $user->id)
        ->exists();
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(['supervisor', 'manager']);
    }

    public function update(User $user, Channel $channel): bool
    {
        return $user->hasAnyRole(['supervisor', 'manager']);
    }

    public function delete(User $user, Channel $channel): bool
    {
        return $user->hasAnyRole(['supervisor', 'manager']);
    }
}
