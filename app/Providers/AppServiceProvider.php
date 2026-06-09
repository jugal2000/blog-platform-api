<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use App\Policies\CategoryPolicy;
use App\Policies\CommentPolicy;
use App\Policies\PostPolicy;
use App\Policies\UserPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Policies are registered explicitly — auto-discovery is NOT relied upon
     * (Section C1: "Every Policy must be explicitly registered").
     *
     * @var array<class-string, class-string>
     */
    private array $policies = [
        Post::class => PostPolicy::class,
        Comment::class => CommentPolicy::class,
        Category::class => CategoryPolicy::class,
        User::class => UserPolicy::class,
    ];

    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        foreach ($this->policies as $model => $policy) {
            Gate::policy($model, $policy);
        }

        // admin role short-circuits every gate check ("full access to everything").
        Gate::before(function (User $user, string $ability) {
            return $user->hasRole('admin') ? true : null;
        });

        // Simple ability gates for role checks not tied to a model.
        Gate::define('access-admin-dashboard', fn (User $user) => $user->hasRole('admin'));
        Gate::define('manage-categories', fn (User $user) => $user->hasRole('admin'));

        $this->configureRateLimiters();
    }

    /**
     * Section C1 — Rate Limiting.
     */
    private function configureRateLimiters(): void
    {
        // Authenticated: 300/min; Unauthenticated: 60/min. Applied as the "api" limiter.
        RateLimiter::for('api', function (Request $request) {
            return $request->user()
                ? Limit::perMinute(300)->by('user:'.$request->user()->id)
                : Limit::perMinute(60)->by('ip:'.$request->ip());
        });

        // Login: 5/min per IP. The 429 response carries a Retry-After header automatically.
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by('login:'.$request->ip());
        });

        // Post like: 10/min per user.
        RateLimiter::for('likes', function (Request $request) {
            $key = $request->user()?->id ?? $request->ip();

            return Limit::perMinute(10)->by('like:'.$key);
        });
    }
}
