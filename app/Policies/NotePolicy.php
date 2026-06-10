<?php

namespace App\Policies;

use App\Models\Note;
use App\Models\User;
use App\Models\Customer;

class NotePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Customer $customer): bool
    {
        // Supervisor/Manager can view all notes
        if ($user->hasAnyRole(['supervisor', 'manager'])) {
            return true;
        }
        if ($customer && $customer->assign_users()->where('user_id', $user->id)->exists()) {
            return true;
        }
        if($user->hasRole('sale')) {
            return $customer->is_public || $customer->is_sale;
        }
        if ($user->hasRole('viewer')) {
            return $customer->is_public || $customer->is_viewer;
        }
        if ($user->hasRole('logistics')) {
            return $customer->is_public || $customer->is_logistics;
        }
        
        // Users can view non-private notes or notes they authored
        return false;
    }

    public function create(User $user, Customer $customer): bool
    {
        if ($user->hasRole('supervisor') || $user->hasRole('manager')) {
            return true;
        }
        if ($customer && $customer->assign_users()->where('user_id', $user->id)->exists()) {
            return true;
        }
        if($user->hasRole('sale')) {
            return $customer->is_public || $customer->is_sale;
        }
        if ($user->hasRole('viewer')) {
            return $customer->is_public || $customer->is_viewer;
        }
        if ($user->hasRole('logistics')) {
            return $customer->is_public || $customer->is_logistics;
        }
        
        return false;
    }

    public function update(User $user, Note $note): bool
    {
        if ($user->hasRole('supervisor') || $user->hasRole('manager')) {
            return true;
        }
        if ($note->customer && $note->customer->assign_users()->where('user_id', $user->id)->exists()) {
            return true;
        }
        if($user->hasRole('sale')) {
            return $note->customer->is_public || $note->customer->is_sale;
        }
        if ($user->hasRole('viewer')) {
            return $note->customer->is_public || $note->customer->is_viewer;
        }
        if ($user->hasRole('logistics')) {
            return $note->customer->is_public || $note->customer->is_logistics;
        }
        
        return false;
    }
    public function pin(User $user, Note $note): bool
    {
        // Only author or supervisor/manager can pin
        return $user->id === $note->user_id || $user->hasAnyRole(['supervisor', 'manager']);
    }
    public function archive(User $user, Note $note): bool
    {
        // Only author or supervisor/manager can archive
        return $user->id === $note->user_id || $user->hasAnyRole(['supervisor', 'manager']);
    }
}