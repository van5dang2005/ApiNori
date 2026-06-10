<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class CommentMentionNotification extends Notification 
{
    protected $comment;
    protected $sender;

    public function __construct($comment, $sender)
    {
        $this->comment = $comment;
        $this->sender = $sender;
    }

    public function via($notifiable)
    {
        return ['database']; // thêm 'mail' nếu muốn gửi email
    }

    public function toArray($notifiable)
    {
        return [
            'comment_id' => $this->comment->id,
            'customer_id' => $this->comment->note->customer_id,
            'customer_name' => $this->comment->note->customer->name ?? null,
            'content' => $this->comment->text,
            'type' => 'mention',
            'category' => $this->comment->note->category,
            'sender' => [
                'id' => $this->sender->id,
                'name' => $this->sender->name,
            ],
            'created_at' => $this->comment->note->created_at,
        ];
    }
}