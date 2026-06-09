<?php

namespace App\Http\Requests\Comment;

/**
 * Editing reuses the create rules and the all-HTML-stripped sanitisation.
 */
class UpdateCommentRequest extends StoreCommentRequest {}
