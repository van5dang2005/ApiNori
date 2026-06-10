<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class Note extends Model
{
    protected $fillable = [
        'customer_id',
        'user_id',
        'content',
        'category',
        'log_type',
        'priority',
        'status',
        'is_private',
        'is_archived',
        'is_pinned',
        'deadline',
        'attachments',
        'assign_id'
    ];
    protected $casts = [
        'attachments' => 'json',
        'is_private' => 'boolean',
    ];

    public function getAttachmentsAttribute($value)
    {
        if (empty($value)) {
            return [];
        }

        $attachments = is_string($value) ? json_decode($value, true) : $value;

        return collect($attachments)
            ->filter(fn ($f) => isset($f['path']))
            ->map(fn ($f) => [
                'name' => $f['name'] ?? null,
                'url'  => Storage::disk('public')->url($f['path']),
                'size' => $f['size'] ?? null,
                'type' => $f['type'] ?? null,
            ])
            ->values()
            ->toArray();
    }
    protected $with = ['user'];

    // User relationship
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    // Customer relationship
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
    // Comments người dùng gửi
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }
    public function assign_user()
    {
        return $this->belongsTo(User::class, 'assign_id');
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
        static::creating(function (Note $note) {
            // chỉ set khi CREATE
            if (Auth::check()) {
                $note->user_id = Auth::id();
            }
        });
    }
}