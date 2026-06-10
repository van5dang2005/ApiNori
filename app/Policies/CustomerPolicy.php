<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\User;

class CustomerPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Customer $customer): bool
    {
        if ($user->hasRole('supervisor') || $user->hasRole('manager')) {
            return true;
        }
        if ($customer && $customer->assign_users()->where('user_id', $user->id)->exists()) {
            return true;
        }
        if ($user->hasRole('sale')) {
            return $customer->is_public || $customer->is_sale;
        }
        if ($user->hasRole('viewer')) {
            return $customer->is_public || $customer->is_viewer;
        }
        if ($user->hasRole('logistics')) {
            return $customer->is_public || $customer->is_logistics;
        }
       
        return $customer->is_public;
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(['supervisor', 'manager']);
    }

    public function update(User $user, Customer $customer): bool
    {
        if ($user->hasRole('supervisor') || $user->hasRole('manager')) {
            return true;
        }

        return false;
    }

    public function delete(User $user, Customer $customer): bool
    {
        return $user->hasAnyRole(['supervisor', 'manager']);
    }
}
