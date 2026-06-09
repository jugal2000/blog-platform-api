<?php

namespace App\Notifications;

use App\Models\Post;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** Sent to every follower of the author when a post is published (Section B4). */
class PostPublishedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Post $post) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'post_published',
            'message' => "{$this->post->author->name} published a new post: \"{$this->post->title}\".",
            'post_id' => $this->post->id,
            'post_slug' => $this->post->slug,
            'author_id' => $this->post->user_id,
        ];
    }
}
