<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class NoteAssignedNotification extends Notification 
{
    protected $note;
    protected $sender;

    public function __construct($note, $sender)
    {
        $this->note = $note;
        $this->sender = $sender;
    }

    public function via($notifiable)
    {
        return ['database']; // thêm 'mail' nếu muốn gửi email
    }

    public function toArray($notifiable)
    {
        return [
            'note_id' => $this->note->id,
            'customer_id' => $this->note->customer_id,
            'customer_name' => $this->note->customer->name ?? null,
            'content' => $this->note->content,
            'type' => 'assignment',
            'category' => $this->note->category,
            'sender' => [
                'id' => $this->sender->id,
                'name' => $this->sender->name,
            ],
            'created_at' => $this->note->created_at,
        ];
    }
}