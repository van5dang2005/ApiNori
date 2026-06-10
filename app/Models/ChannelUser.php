<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

class ChannelUser extends Pivot
{
    protected $table = 'channel_user';

    protected $fillable = [
        'channel_id',
        'user_id',
        'last_read_message_id',
        'last_read_at',
    ];

    public $timestamps = false;
}