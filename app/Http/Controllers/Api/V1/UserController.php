<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    /** POST /users/{id}/follow — toggle follow/unfollow. */
    public function follow(Request $request, User $user): JsonResponse
    {
        $me = $request->user();

        // A user cannot follow themselves (Section B2).
        if ($me->id === $user->id) {
            throw ValidationException::withMessages([
                'user' => ['You cannot follow yourself.'],
            ]);
        }

        $alreadyFollowing = $me->following()->where('following_id', $user->id)->exists();

        if ($alreadyFollowing) {
            $me->following()->detach($user->id);
            $following = false;
        } else {
            // syncWithoutDetaching prevents duplicate rows (Section B2).
            $me->following()->syncWithoutDetaching([$user->id]);
            $following = true;
        }

        return response()->json([
            'following' => $following,
            'followers_count' => $user->followers()->count(),
        ]);
    }

    /** GET /users/{id}/followers */
    public function followers(User $user): AnonymousResourceCollection
    {
        return UserResource::collection($user->followers()->paginate(15));
    }

    /** GET /users/{id}/following */
    public function following(User $user): AnonymousResourceCollection
    {
        return UserResource::collection($user->following()->paginate(15));
    }

    /** DELETE /users/{id} — admin only; soft delete the account. */
    public function destroy(User $user): JsonResponse
    {
        $this->authorize('delete', $user);

        $user->delete();

        return response()->json(['message' => 'User deleted.']);
    }
}
