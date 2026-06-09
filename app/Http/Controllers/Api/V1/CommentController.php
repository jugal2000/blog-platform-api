<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Comment\ReplyCommentRequest;
use App\Http\Requests\Comment\StoreCommentRequest;
use App\Http\Requests\Comment\UpdateCommentRequest;
use App\Http\Resources\CommentResource;
use App\Models\Comment;
use App\Models\Post;
use App\Notifications\CommentAddedNotification;
use App\Notifications\CommentReplyNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CommentController extends Controller
{
    /** GET /posts/{slug}/comments — top-level only, paginated, with reply_count. */
    public function index(string $slug): AnonymousResourceCollection
    {
        $post = Post::where('slug', $slug)->firstOrFail();

        $comments = $post->comments()
            ->whereNull('parent_id')
            ->with('author')
            ->withCount('replies')
            ->latest()
            ->paginate(10);

        return CommentResource::collection($comments);
    }

    /** POST /posts/{slug}/comments — add a top-level comment. */
    public function store(StoreCommentRequest $request, string $slug): JsonResponse
    {
        $post = Post::where('slug', $slug)->firstOrFail();

        $comment = $post->comments()->create([
            'user_id' => $request->user()->id,
            'body' => $request->input('body'),
        ]);

        // Notify the post owner — but not when they comment on their own post.
        if ($post->user_id !== $request->user()->id) {
            $post->loadMissing('author');
            $post->author->notify(new CommentAddedNotification($comment));
        }

        return (new CommentResource($comment->load('author')))
            ->response()
            ->setStatusCode(201);
    }

    /** POST /posts/{slug}/comments/{id}/reply — reject if target is itself a reply. */
    public function reply(ReplyCommentRequest $request, string $slug, Comment $comment): JsonResponse
    {
        $post = Post::where('slug', $slug)->firstOrFail();
        abort_unless($comment->post_id === $post->id, 404);

        // One level of threading only (Section A4).
        if ($comment->isReply()) {
            return response()->json([
                'message' => 'You cannot reply to a reply.',
            ], 422);
        }

        $reply = $post->comments()->create([
            'user_id' => $request->user()->id,
            'parent_id' => $comment->id,
            'body' => $request->input('body'),
        ]);

        // Notify the parent comment owner (skip self-replies).
        if ($comment->user_id !== $request->user()->id) {
            $comment->loadMissing('author');
            $comment->author->notify(new CommentReplyNotification($reply));
        }

        return (new CommentResource($reply->load('author')))
            ->response()
            ->setStatusCode(201);
    }

    /** PUT /comments/{id} — edit own comment, only within 15 minutes. */
    public function update(UpdateCommentRequest $request, Comment $comment): CommentResource
    {
        $this->authorize('update', $comment);

        if (! $comment->isWithinEditWindow()) {
            abort(403, 'The edit window for this comment has passed.');
        }

        $comment->update(['body' => $request->input('body')]);

        return new CommentResource($comment->load('author'));
    }

    /** DELETE /comments/{id} — soft delete; cascade soft-delete replies. */
    public function destroy(Comment $comment): JsonResponse
    {
        $this->authorize('delete', $comment);

        // Deleting a parent cascade-soft-deletes its replies (Section A4).
        if (! $comment->isReply()) {
            $comment->replies()->delete();
        }
        $comment->delete();

        return response()->json(['message' => 'Comment deleted.']);
    }
}
