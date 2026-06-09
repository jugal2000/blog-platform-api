<?php

namespace App\Notifications;

use App\Models\Post;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** Sent to the post owner when like count reaches 10, 50, 100, or 500 (Section B4). */
class LikeMilestoneNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Post $post, public int $milestone) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'like_milestone',
            'message' => "Your post \"{$this->post->title}\" reached {$this->milestone} likes!",
            'post_id' => $this->post->id,
            'milestone' => $this->milestone,
        ];
    }
}
