<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;

class Comment extends Model
{
    protected $fillable = [
        'note_id',
        'user_id',
        'parent_id',
        'text',
        'attachments',
    ];
    protected $casts = [
        'attachments' => 'json',
    ];

    protected $with = ['user'];

    // User relationship
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    // Comment relationship
    public function note(): BelongsTo
    {
        return $this->belongsTo(Note::class);
    }

    // Scope for visible notes
    public function scopeVisibleFor($query, User $user)
    {
        // Regular users can only see non-private notes or notes they authored
        return $query->where(function ($q) use ($user) {
            $q->Where('user_id', $user->id);
        });
    }
    protected static function booted()
    {
        static::creating(function (Comment $comment) {
            // chỉ set khi CREATE
            if (Auth::check()) {
                $comment->user_id = Auth::id();
            }
        });
    }
}