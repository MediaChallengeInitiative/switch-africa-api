<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateUserRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * User Controller - Optimized for High Performance
 *
 * Handles user profile management with caching and optimization
 */
class UserController extends Controller
{
    /**
     * Cache TTL for user data (10 minutes)
     */
    private const CACHE_TTL = 600;

    /**
     * Get paginated list of users
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'per_page' => 'integer|min:1|max:100',
            'search' => 'string|max:255',
            'country' => 'string|size:2',
            'verified' => 'boolean',
            'sort' => 'string|in:name,created_at,last_active_at',
            'direction' => 'string|in:asc,desc',
        ]);

        $perPage = $request->integer('per_page', 20);
        $search = $request->string('search')->trim();
        $country = $request->string('country');
        $verified = $request->boolean('verified');
        $sort = $request->string('sort', 'created_at');
        $direction = $request->string('direction', 'desc');

        $cacheKey = "users.index." . md5(serialize($request->all()));

        $users = Cache::remember(
            $cacheKey,
            300, // 5 minutes for list caching
            function () use ($perPage, $search, $country, $verified, $sort, $direction) {
                $query = User::query()
                    ->active()
                    ->withBasicRelations()
                    ->with(['profile' => function ($query) {
                        $query->public();
                    }]);

                if ($search->isNotEmpty()) {
                    $query->where(function ($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%")
                          ->orWhere('email', 'like', "%{$search}%")
                          ->orWhereHas('profile', function ($subQ) use ($search) {
                              $subQ->where('display_name', 'like', "%{$search}%")
                                   ->orWhere('bio', 'like', "%{$search}%");
                          });
                    });
                }

                if ($country->isNotEmpty()) {
                    $query->fromCountry($country->toString());
                }

                if ($verified !== null) {
                    $query->whereHas('profile', function ($q) use ($verified) {
                        $q->where('is_verified', $verified);
                    });
                }

                return $query->orderBy($sort->toString(), $direction->toString())
                             ->paginate($perPage);
            }
        );

        return response()->json([
            'data' => UserResource::collection($users->items()),
            'meta' => [
                'current_page' => $users->currentPage(),
                'per_page' => $users->perPage(),
                'total' => $users->total(),
                'last_page' => $users->lastPage(),
            ],
        ]);
    }

    /**
     * Get specific user by ID
     */
    public function show(Request $request, User $user): JsonResponse
    {
        // Check if profile is public or user is viewing their own profile
        if (!$user->profile?->is_public && $request->user()?->id !== $user->id) {
            return response()->json([
                'message' => 'This profile is private.',
            ], 403);
        }

        $cachedUser = Cache::remember(
            "user.show.{$user->id}",
            self::CACHE_TTL,
            fn () => $user->load([
                'profile',
                'communities' => function ($query) {
                    $query->public()
                          ->withPivot(['role', 'joined_at'])
                          ->wherePivot('is_approved', true)
                          ->limit(5);
                },
                'publishedContent' => function ($query) {
                    $query->select(['id', 'title', 'slug', 'excerpt', 'published_at', 'view_count', 'like_count'])
                          ->orderBy('published_at', 'desc')
                          ->limit(5);
                },
            ])
        );

        return response()->json([
            'data' => new UserResource($cachedUser),
        ]);
    }

    /**
     * Update authenticated user's profile
     */
    public function update(UpdateUserRequest $request): JsonResponse
    {
        $user = $request->user();

        try {
            DB::beginTransaction();

            // Update user data
            $user->update($request->only([
                'name',
                'email',
                'phone',
                'timezone',
                'language',
            ]));

            // Update profile data
            $profileData = $request->only([
                'display_name',
                'bio',
                'location',
                'website',
                'date_of_birth',
                'gender',
                'occupation',
                'education',
                'company',
                'skills',
                'is_public',
            ]);

            if ($profileData) {
                $user->profile()->updateOrCreate(
                    ['user_id' => $user->id],
                    $profileData
                );
            }

            DB::commit();

            // Clear caches
            $user->clearCache();

            // Reload user with profile
            $user->load('profile');

            return response()->json([
                'message' => 'Profile updated successfully',
                'data' => new UserResource($user),
            ]);

        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'message' => 'Profile update failed',
                'error' => 'An error occurred while updating your profile.',
            ], 500);
        }
    }

    /**
     * Deactivate user account
     */
    public function deactivate(Request $request): JsonResponse
    {
        $user = $request->user();

        $user->update(['is_active' => false]);

        // Revoke all tokens
        $user->tokens()->delete();

        // Clear caches
        $user->clearCache();

        return response()->json([
            'message' => 'Account deactivated successfully',
        ]);
    }

    /**
     * Get user statistics
     */
    public function stats(Request $request, User $user): JsonResponse
    {
        // Check if user can view these stats
        if ($request->user()?->id !== $user->id && !$request->user()?->isAdmin()) {
            return response()->json([
                'message' => 'Unauthorized to view these statistics.',
            ], 403);
        }

        $stats = Cache::remember(
            "user.stats.{$user->id}",
            self::CACHE_TTL,
            fn () => [
                'user' => $user->getStats(),
                'profile' => $user->profile?->getStats() ?? [],
                'content' => [
                    'total_published' => $user->publishedContent()->count(),
                    'total_views' => $user->publishedContent()->sum('view_count'),
                    'total_likes' => $user->publishedContent()->sum('like_count'),
                    'total_shares' => $user->publishedContent()->sum('share_count'),
                ],
                'communities' => [
                    'member_of' => $user->communities()->count(),
                    'moderating' => $user->communities()->wherePivot('role', 'moderator')->count(),
                    'admin_of' => $user->communities()->wherePivot('role', 'admin')->count(),
                ],
            ]
        );

        return response()->json([
            'data' => $stats,
        ]);
    }

    /**
     * Search users
     */
    public function search(Request $request): JsonResponse
    {
        $request->validate([
            'q' => 'required|string|min:2|max:255',
            'limit' => 'integer|min:1|max:50',
            'country' => 'string|size:2',
            'skills' => 'array',
            'skills.*' => 'string|max:100',
        ]);

        $query = $request->string('q')->trim();
        $limit = $request->integer('limit', 20);
        $country = $request->string('country');
        $skills = $request->array('skills');

        $cacheKey = "users.search." . md5($query . serialize($request->all()));

        $users = Cache::remember(
            $cacheKey,
            300, // 5 minutes
            function () use ($query, $limit, $country, $skills) {
                $queryBuilder = User::query()
                    ->active()
                    ->withBasicRelations()
                    ->whereHas('profile', function ($q) {
                        $q->public();
                    });

                // Full-text search on name and profile fields
                $queryBuilder->where(function ($q) use ($query) {
                    $q->where('name', 'like', "%{$query}%")
                      ->orWhere('email', 'like', "%{$query}%")
                      ->orWhereHas('profile', function ($subQ) use ($query) {
                          $subQ->where('display_name', 'like', "%{$query}%")
                               ->orWhere('bio', 'like', "%{$query}%")
                               ->orWhere('location', 'like', "%{$query}%")
                               ->orWhere('occupation', 'like', "%{$query}%");
                      });
                });

                if ($country->isNotEmpty()) {
                    $queryBuilder->fromCountry($country->toString());
                }

                if (!empty($skills)) {
                    $queryBuilder->whereHas('profile', function ($q) use ($skills) {
                        $q->withSkills($skills);
                    });
                }

                return $queryBuilder
                    ->orderBy('last_active_at', 'desc')
                    ->limit($limit)
                    ->get();
            }
        );

        return response()->json([
            'data' => UserResource::collection($users),
            'meta' => [
                'query' => $query->toString(),
                'count' => $users->count(),
                'limit' => $limit,
            ],
        ]);
    }

    /**
     * Get users by location
     */
    public function byLocation(Request $request): JsonResponse
    {
        $request->validate([
            'location' => 'required|string|max:255',
            'radius' => 'integer|min:1|max:1000', // km radius for future geo-search
            'limit' => 'integer|min:1|max:50',
        ]);

        $location = $request->string('location')->trim();
        $limit = $request->integer('limit', 20);

        $cacheKey = "users.location." . md5($location . $limit);

        $users = Cache::remember(
            $cacheKey,
            self::CACHE_TTL,
            function () use ($location, $limit) {
                return User::query()
                    ->active()
                    ->withBasicRelations()
                    ->whereHas('profile', function ($q) use ($location) {
                        $q->public()
                          ->fromLocation($location->toString());
                    })
                    ->orderBy('last_active_at', 'desc')
                    ->limit($limit)
                    ->get();
            }
        );

        return response()->json([
            'data' => UserResource::collection($users),
            'meta' => [
                'location' => $location->toString(),
                'count' => $users->count(),
            ],
        ]);
    }
}
