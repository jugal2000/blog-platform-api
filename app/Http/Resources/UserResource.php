<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            // Email only visible to the user themselves or an admin.
            'email' => $this->when($this->canSeeEmail($request), $this->email),
            'bio' => $this->bio,
            'avatar_url' => $this->avatar_url,
            'email_verified' => $this->email_verified_at !== null,
            'roles' => $this->whenLoaded('roles', fn () => $this->roles->pluck('name')),
            'followers_count' => $this->whenCounted('followers'),
            'following_count' => $this->whenCounted('following'),
            'posts_count' => $this->whenCounted('posts'),
            'created_at' => $this->created_at,
        ];
    }

    private function canSeeEmail(Request $request): bool
    {
        $current = $request->user();

        return $current !== null
            && ($current->id === $this->id || $current->hasRole('admin'));
    }
}
