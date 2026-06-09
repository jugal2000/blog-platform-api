<?php

namespace App\Notifications;

use App\Models\Comment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** Sent to the parent comment's owner when someone replies (Section B4). */
class CommentReplyNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Comment $reply) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'comment_reply',
            'message' => "{$this->reply->author->name} replied to your comment.",
            'post_id' => $this->reply->post_id,
            'comment_id' => $this->reply->id,
            'parent_id' => $this->reply->parent_id,
            'actor_id' => $this->reply->user_id,
        ];
    }
}
