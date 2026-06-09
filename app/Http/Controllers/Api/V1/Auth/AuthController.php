<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\AvatarUploadRequest;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Models\Role;
use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use App\Services\ImageService;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(private readonly ImageService $images) {}

    /** POST /auth/register — create user, assign reader role, send verification. */
    public function register(RegisterRequest $request): JsonResponse
    {
        $user = User::create($request->safe()->only('name', 'email', 'password', 'bio'));

        // reader is assigned on registration (Section B1).
        $readerId = Role::where('name', Role::READER)->value('id');
        if ($readerId) {
            $user->roles()->attach($readerId);
        }

        // database + email notification carrying the verification link.
        $user->notify(new VerifyEmailNotification);

        // Return the user resource — NOT a token yet (Section A2).
        return (new UserResource($user->load('roles')))
            ->response()
            ->setStatusCode(201);
    }

    /** POST /auth/login — issue a Sanctum token; blocked until email is verified. */
    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::where('email', $request->input('email'))->first();

        if (! $user || ! Hash::check($request->input('password'), $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        if (! $user->hasVerifiedEmail()) {
            return response()->json([
                'message' => 'Your email address is not verified.',
            ], 403);
        }

        $token = $user->createToken('api')->plainTextToken;

        return response()->json([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => new UserResource($user->load('roles')),
        ]);
    }

    /** POST /auth/logout — revoke the CURRENT token only (Section A2). */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logged out.']);
    }

    /** GET /auth/me */
    public function me(Request $request): UserResource
    {
        return new UserResource(
            $request->user()->loadCount(['followers', 'following', 'posts'])->load('roles')
        );
    }

    /** PUT /auth/profile */
    public function updateProfile(UpdateProfileRequest $request): UserResource
    {
        $user = $request->user();
        $user->fill($request->safe()->only('name', 'bio', 'avatar_url'));
        $user->save();

        return new UserResource($user->load('roles'));
    }

    /** PUT /auth/password — requires the current password. */
    public function updatePassword(ChangePasswordRequest $request): JsonResponse
    {
        $user = $request->user();
        $user->password = $request->input('password');
        $user->save();

        // Optionally invalidate other tokens; keep the current session valid.
        return response()->json(['message' => 'Password updated.']);
    }

    /** POST /auth/avatar — store a 300x300 thumbnail and return the user. */
    public function uploadAvatar(AvatarUploadRequest $request): UserResource
    {
        $user = $request->user();
        $user->avatar_url = $this->images->storeAvatar($request->file('avatar'), $user->avatar_url);
        $user->save();

        return new UserResource($user->load('roles'));
    }

    /** GET /auth/verify-email/{id}/{hash} — signed link target. */
    public function verifyEmail(Request $request, int $id, string $hash): JsonResponse
    {
        $user = User::findOrFail($id);

        if (! hash_equals($hash, sha1($user->getEmailForVerification()))) {
            return response()->json(['message' => 'Invalid verification link.'], 403);
        }

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            event(new Verified($user));
        }

        return response()->json(['message' => 'Email verified.']);
    }
}
