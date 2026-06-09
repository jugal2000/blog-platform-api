<?php

namespace App\Http\Resources;

use App\Models\Comment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CommentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'post_id' => $this->post_id,
            'parent_id' => $this->parent_id,
            'body' => $this->body,
            'author' => new UserResource($this->whenLoaded('author')),
            'reply_count' => $this->whenCounted('replies'),
            'replies' => CommentResource::collection($this->whenLoaded('replies')),
            'editable_until' => $this->created_at?->addMinutes(Comment::EDIT_WINDOW_MINUTES),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
