<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LoginRequest;
use App\Http\Requests\Api\V1\RegisterRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use App\Models\Profile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Authentication Controller - Optimized for High Performance
 *
 * Handles user authentication with rate limiting, caching, and African market optimizations
 */
class AuthController extends Controller
{
    /**
     * Rate limiting key prefix
     */
    private const RATE_LIMIT_PREFIX = 'auth';

    /**
     * Authentication cache TTL (15 minutes)
     */
    private const AUTH_CACHE_TTL = 900;

    /**
     * Register a new user
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $rateLimitKey = self::RATE_LIMIT_PREFIX . '.register.' . $request->ip();

        if (RateLimiter::tooManyAttempts($rateLimitKey, 5)) {
            throw ValidationException::withMessages([
                'email' => ['Too many registration attempts. Please try again later.'],
            ]);
        }

        RateLimiter::hit($rateLimitKey, 3600); // 1 hour lockout

        try {
            DB::beginTransaction();

            // Create user
            $user = User::create([
                'name' => $request->name,
                'email' => $request->email,
                'phone' => $request->phone,
                'password' => $request->password,
                'country_code' => $request->country_code,
                'language' => $request->language ?? 'en',
                'timezone' => $request->timezone ?? 'Africa/Kampala',
            ]);

            // Create user profile
            Profile::create([
                'user_id' => $user->id,
                'preferred_language' => $request->language ?? 'en',
                'notification_preferences' => [
                    'email_notifications' => true,
                    'push_notifications' => true,
                    'community_updates' => true,
                    'content_recommendations' => true,
                    'marketing_emails' => false,
                ],
            ]);

            DB::commit();

            // Generate API token
            $token = $user->createToken('auth-token', ['*'], now()->addDays(30))->plainTextToken;

            // Cache user data
            Cache::put("user.{$user->id}", $user->load('profile'), self::AUTH_CACHE_TTL);

            // Mark user as active
            $user->markAsActive();

            RateLimiter::clear($rateLimitKey);

            return response()->json([
                'message' => 'Registration successful',
                'data' => [
                    'user' => new UserResource($user->load('profile')),
                    'token' => $token,
                    'token_type' => 'Bearer',
                    'expires_at' => now()->addDays(30)->toISOString(),
                ],
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'message' => 'Registration failed',
                'error' => 'An error occurred during registration. Please try again.',
            ], 500);
        }
    }

    /**
     * Login user
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $identifier = $request->login; // Can be email or phone
        $rateLimitKey = self::RATE_LIMIT_PREFIX . '.login.' . $request->ip() . '.' . $identifier;

        if (RateLimiter::tooManyAttempts($rateLimitKey, 5)) {
            throw ValidationException::withMessages([
                'login' => ['Too many login attempts. Please try again later.'],
            ]);
        }

        // Determine if login is email or phone
        $field = filter_var($identifier, FILTER_VALIDATE_EMAIL) ? 'email' : 'phone';

        // Find user by email or phone
        $user = Cache::remember(
            "user.{$field}.{$identifier}",
            300, // 5 minutes
            fn () => User::where($field, $identifier)
                ->active()
                ->with('profile')
                ->first()
        );

        if (!$user || !Hash::check($request->password, $user->password)) {
            RateLimiter::hit($rateLimitKey, 900); // 15 minutes lockout after failed attempt

            throw ValidationException::withMessages([
                'login' => ['The provided credentials are incorrect.'],
            ]);
        }

        // Check if user is active
        if (!$user->is_active) {
            throw ValidationException::withMessages([
                'login' => ['Your account has been deactivated. Please contact support.'],
            ]);
        }

        // Generate API token
        $token = $user->createToken('auth-token', ['*'], now()->addDays(30))->plainTextToken;

        // Cache user data
        Cache::put("user.{$user->id}", $user, self::AUTH_CACHE_TTL);

        // Mark user as active and update last active timestamp
        $user->markAsActive();

        // Clear rate limiting
        RateLimiter::clear($rateLimitKey);

        return response()->json([
            'message' => 'Login successful',
            'data' => [
                'user' => new UserResource($user),
                'token' => $token,
                'token_type' => 'Bearer',
                'expires_at' => now()->addDays(30)->toISOString(),
            ],
        ]);
    }

    /**
     * Get current authenticated user
     */
    public function user(Request $request): JsonResponse
    {
        $user = $request->user();

        // Get cached user data or load fresh
        $cachedUser = Cache::remember(
            "user.{$user->id}",
            self::AUTH_CACHE_TTL,
            fn () => $user->load(['profile', 'communities' => function ($query) {
                $query->withPivot(['role', 'is_approved', 'joined_at'])
                      ->wherePivot('is_approved', true)
                      ->limit(10);
            }])
        );

        // Update last active timestamp
        $user->markAsActive();

        return response()->json([
            'data' => new UserResource($cachedUser),
        ]);
    }

    /**
     * Logout user
     */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        // Revoke current token
        $user->currentAccessToken()->delete();

        // Clear user cache
        Cache::forget("user.{$user->id}");
        Cache::forget("user.profile.{$user->id}");
        Cache::forget("user.stats.{$user->id}");

        return response()->json([
            'message' => 'Logout successful',
        ]);
    }

    /**
     * Change password for authenticated user
     */
    public function changePassword(Request $request): JsonResponse
    {
        $request->validate([
            'current_password' => 'required|string',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $user = $request->user();

        if (!Hash::check($request->current_password, $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['The provided password is incorrect.'],
            ]);
        }

        $user->update(['password' => $request->password]);

        // Clear cache
        $user->clearCache();

        return response()->json([
            'message' => 'Password changed successfully',
        ]);
    }
}