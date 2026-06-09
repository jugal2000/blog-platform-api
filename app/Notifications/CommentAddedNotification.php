<?php

namespace App\Notifications;

use App\Models\Comment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** Sent to the post owner when a comment is added (skipped if commenter == owner). */
class CommentAddedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Comment $comment) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'comment_added',
            'message' => "{$this->comment->author->name} commented on your post.",
            'post_id' => $this->comment->post_id,
            'comment_id' => $this->comment->id,
            'actor_id' => $this->comment->user_id,
        ];
    }
}
