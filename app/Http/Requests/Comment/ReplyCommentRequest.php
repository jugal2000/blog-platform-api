<?php

namespace App\Http\Requests\Comment;

/**
 * Same validation + HTML stripping as a top-level comment.
 */
class ReplyCommentRequest extends StoreCommentRequest {}
