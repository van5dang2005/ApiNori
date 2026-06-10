<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Channel extends Model
{
    protected $fillable = [
        'name',
        'description',
        'type',
        'is_private',
    ];
    protected $appends = ['user_ids'];
    protected $casts = [
        'is_private' => 'boolean',
    ];
    protected $guarded = [
        'user_id',
    ];
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->using(ChannelUser::class)
            ->withPivot(['last_read_message_id', 'last_read_at']);
    }
    protected static function booted()
    {
        static::creating(function (Channel $channel) {
            // chỉ set khi CREATE
            if (Auth::check()) {
                $channel->user_id = Auth::id();
            }
        });
        static::created(function (Channel $channel) {
            if (Auth::check()) {
                $channel->users()->attach(Auth::id());
            }
        });
    }
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'messageable_id')
                    ->where('messageable_type', Channel::class);
    }

    public function latestMessage()
    {
        return $this->messages()->latest()->first();
    }
    public function getUserIdsAttribute()
    {
        // Vì bạn đã load users rồi nên dùng collection cho nhanh
        if ($this->relationLoaded('users')) {
            return $this->users->pluck('id')->values();
        }

        return $this->users()->pluck('users.id')->values();
    }
    // Scope for visible notes
    public function scopeVisibleFor($query, User $user)
    {
        if ($user->hasRole('supervisor') || $user->hasRole('manager')) {
            return $query;
        }
        else{
            // Regular users can only see non-private notes or notes they authored
            return $query->where(function ($q) use ($user) {
                    $q->where('is_private', false)
                    ->orWhere('user_id', $user->id)
                    ->orWhereHas('users', function ($q2) use ($user) {
                        $q2->where('user_id', $user->id);
                    });
            });
        }
    }
}
