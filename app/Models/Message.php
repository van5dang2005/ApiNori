<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Message extends Model
{
    protected $fillable = [
        'user_id',
        'messageable_id',
        'messageable_type',
        'content',
        'attachments',
        'read_at',
    ];

    protected $casts = [
        'attachments' => 'json',
        'read_at' => 'datetime',
    ];
    protected $hidden = ['readers'];

    // Relationship với User (người gửi)
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
    // Polymorphic relationship - có thể là Channel hoặc User (direct message)
    public function messageable(): MorphTo
    {
        return $this->morphTo();
    }
    
}