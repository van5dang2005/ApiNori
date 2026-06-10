<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\User;

class Customer extends Model
{
    protected $fillable = [
        'name',
        'company',
        'email',
        'status',
        'is_public',
        'is_viewer',
        'is_logistics',
        'is_sale',
        'is_archived',
    ];

    protected $casts = [
        'is_public' => 'boolean',
        'is_viewer' => 'boolean',
        'is_logistics' => 'boolean',
        'is_sale' => 'boolean',
        'is_archived' => 'boolean',
    ];

    public function assign_users()
    {
        return $this->hasMany(CustomerAssign::class);
    }

    public function scopeVisibleFor($query, User $user)
    {
        if ($user->hasRole('supervisor') || $user->hasRole('manager')) {
            return $query;
        }

        if ($user->hasRole('sale')) {
            return $query->where(function ($q) use ($user) {
                $q->where('is_public', true)
                ->orWhere('is_sale', true)
                ->orWhereHas('assign_users', function ($q2) use ($user) {
                    $q2->where('user_id', $user->id);
                });
            });
        }

        if ($user->hasRole('viewer')) {
            return $query->where(function ($q) use ($user) {
                $q->where('is_public', true)
                ->orWhere('is_viewer', true)
                ->orWhereHas('assign_users', function ($q2) use ($user) {
                    $q2->where('user_id', $user->id);
                });
            });
        }

        if ($user->hasRole('logistics')) {
            return $query->where(function ($q) use ($user) {
                $q->where('is_public', true)
                ->orWhere('is_logistics', true)
                ->orWhereHas('assign_users', function ($q2) use ($user) {
                    $q2->where('user_id', $user->id);
                });
            });
        }

        return $query->where(function ($q) use ($user) {
            $q->where('is_public', true)
            ->orWhereHas('assign_users', function ($q2) use ($user) {
                $q2->where('user_id', $user->id);
            });
        });
    }
}
