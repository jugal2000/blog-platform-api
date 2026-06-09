<?php

use App\Http\Controllers\Api\V1\Admin\DashboardController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\CommentController;
use App\Http\Controllers\Api\V1\FeedController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\PostController;
use App\Http\Controllers\Api\V1\PostCoverController;
use App\Http\Controllers\Api\V1\SearchController;
use App\Http\Controllers\Api\V1\TagController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1 routes
|--------------------------------------------------------------------------
| Global limiter "api": 60/min unauthenticated, 300/min authenticated.
*/
Route::prefix('v1')->middleware('throttle:api')->group(function () {

    // ---- Auth (public) ----------------------------------------------------
    Route::post('auth/register', [AuthController::class, 'register']);
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:login');

    // Signed email-verification link target.
    Route::get('auth/verify-email/{id}/{hash}', [AuthController::class, 'verifyEmail'])
        ->middleware('signed')
        ->name('verification.verify');

    // ---- Public reads -----------------------------------------------------
    // NOTE: "trending" is declared before "{slug}" so it isn't captured as a slug.
    Route::get('posts/trending', [PostController::class, 'trending'])->name('posts.trending');
    Route::get('posts', [PostController::class, 'index'])->name('posts.index');
    Route::get('posts/{slug}', [PostController::class, 'show'])->name('posts.show');
    Route::get('posts/{slug}/comments', [CommentController::class, 'index'])->name('posts.comments.index');

    Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');
    Route::get('categories/{category}', [CategoryController::class, 'show'])->name('categories.show');
    Route::get('tags', [TagController::class, 'index'])->name('tags.index');
    Route::get('tags/{tag}', [TagController::class, 'show'])->name('tags.show');

    Route::get('search', [SearchController::class, 'index'])->name('search.index');

    // ---- Authenticated ----------------------------------------------------
    Route::middleware('auth:sanctum')->group(function () {

        // Account
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::get('auth/me', [AuthController::class, 'me']);
        Route::put('auth/profile', [AuthController::class, 'updateProfile']);
        Route::put('auth/password', [AuthController::class, 'updatePassword']);
        Route::post('auth/avatar', [AuthController::class, 'uploadAvatar']);

        // Feed + notifications
        Route::get('feed', [FeedController::class, 'index']);
        Route::get('notifications', [NotificationController::class, 'index']);
        Route::patch('notifications/read-all', [NotificationController::class, 'markAllAsRead']);
        Route::patch('notifications/{id}/read', [NotificationController::class, 'markAsRead']);

        // Following
        Route::post('users/{user}/follow', [UserController::class, 'follow']);
        Route::get('users/{user}/followers', [UserController::class, 'followers']);
        Route::get('users/{user}/following', [UserController::class, 'following']);

        // Comments (write)
        Route::post('posts/{slug}/comments', [CommentController::class, 'store']);
        Route::post('posts/{slug}/comments/{comment}/reply', [CommentController::class, 'reply']);
        Route::put('comments/{comment}', [CommentController::class, 'update']);
        Route::delete('comments/{comment}', [CommentController::class, 'destroy']);

        // Likes (10/min per user)
        Route::post('posts/{slug}/like', [PostController::class, 'toggleLike'])->middleware('throttle:likes');

        // Post management — create requires a verified email (Section A3).
        Route::middleware('verified.api')->group(function () {
            Route::post('posts', [PostController::class, 'store']);
            Route::put('posts/{slug}', [PostController::class, 'update']);
            Route::delete('posts/{slug}', [PostController::class, 'destroy']);
            Route::patch('posts/{slug}/restore', [PostController::class, 'restore']);
            Route::patch('posts/{slug}/status', [PostController::class, 'updateStatus']);
            Route::post('posts/{slug}/cover', [PostCoverController::class, 'store']);
            Route::delete('posts/{slug}/cover', [PostCoverController::class, 'destroy']);
        });

        // Category management — admin only.
        Route::post('categories', [CategoryController::class, 'store'])->middleware('role:admin');

        // ---- Admin --------------------------------------------------------
        Route::middleware('role:admin')->group(function () {
            Route::get('admin/dashboard', [DashboardController::class, 'index']);
            Route::delete('users/{user}', [UserController::class, 'destroy']);
        });
    });
});
