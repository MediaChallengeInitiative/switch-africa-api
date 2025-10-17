<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreContentRequest;
use App\Http\Requests\Api\V1\UpdateContentRequest;
use App\Http\Resources\Api\V1\ContentResource;
use App\Models\Content;
use App\Models\Community;
use App\Jobs\ProcessMediaUpload;
use App\Jobs\UpdateContentStatistics;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Content Controller - Optimized for High Performance
 *
 * Handles content management with advanced caching, queued processing, and African market features
 */
class ContentController extends Controller
{
    /**
     * Cache TTL for content data (10 minutes)
     */
    private const CACHE_TTL = 600;

    /**
     * List content with advanced filtering and caching
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'per_page' => 'integer|min:1|max:100',
            'type' => 'string|in:article,news,opinion,interview,video,podcast,photo',
            'community_id' => 'integer|exists:communities,id',
            'user_id' => 'integer|exists:users,id',
            'country' => 'string|size:2',
            'featured' => 'boolean',
            'premium' => 'boolean',
            'tags' => 'array',
            'tags.*' => 'string|max:50',
            'sort' => 'string|in:published_at,view_count,like_count,share_count',
            'direction' => 'string|in:asc,desc',
            'search' => 'string|max:255',
        ]);

        $perPage = $request->integer('per_page', 20);
        $type = $request->string('type');
        $communityId = $request->integer('community_id');
        $userId = $request->integer('user_id');
        $country = $request->string('country');
        $featured = $request->boolean('featured');
        $premium = $request->boolean('premium');
        $tags = $request->array('tags');
        $sort = $request->string('sort', 'published_at');
        $direction = $request->string('direction', 'desc');
        $search = $request->string('search')->trim();

        $cacheKey = 'content.index.' . md5(serialize($request->all()));

        $content = Cache::remember(
            $cacheKey,
            300, // 5 minutes for list caching
            function () use ($perPage, $type, $communityId, $userId, $country, $featured, $premium, $tags, $sort, $direction, $search) {
                $query = Content::query()
                    ->published()
                    ->withBasicRelations();

                if ($type->isNotEmpty()) {
                    $query->byType($type->toString());
                }

                if ($communityId) {
                    $query->forCommunity($communityId);
                }

                if ($userId) {
                    $query->byAuthor($userId);
                }

                if ($country->isNotEmpty()) {
                    $query->whereHas('user', function ($q) use ($country) {
                        $q->fromCountry($country->toString());
                    });
                }

                if ($featured !== null) {
                    if ($featured) {
                        $query->featured();
                    }
                }

                if ($premium !== null) {
                    if ($premium) {
                        $query->premium();
                    }
                }

                if (!empty($tags)) {
                    $query->withTags($tags);
                }

                if ($search->isNotEmpty()) {
                    $query->search($search->toString());
                }

                return $query->orderBy($sort->toString(), $direction->toString())
                             ->paginate($perPage);
            }
        );

        return response()->json([
            'data' => ContentResource::collection($content->items()),
            'meta' => [
                'current_page' => $content->currentPage(),
                'per_page' => $content->perPage(),
                'total' => $content->total(),
                'last_page' => $content->lastPage(),
            ],
        ]);
    }

    /**
     * Store new content
     */
    public function store(StoreContentRequest $request): JsonResponse
    {
        try {
            DB::beginTransaction();

            $content = Content::create([
                'title' => $request->title,
                'body' => $request->body,
                'excerpt' => $request->excerpt,
                'type' => $request->type,
                'status' => $request->status ?? 'draft',
                'is_featured' => $request->boolean('is_featured', false),
                'is_premium' => $request->boolean('is_premium', false),
                'user_id' => $request->user()->id,
                'community_id' => $request->community_id,
                'tags' => $request->tags,
                'metadata' => $request->metadata,
                'featured_image_url' => $request->featured_image_url,
                'source_url' => $request->source_url,
                'published_at' => $request->status === 'published' ? now() : null,
            ]);

            // Process media uploads asynchronously
            if ($request->has('media_files')) {
                ProcessMediaUpload::dispatch($content, $request->media_files);
            }

            DB::commit();

            // Update community content count if content is published
            if ($content->status === 'published' && $content->community_id) {
                UpdateContentStatistics::dispatch($content->community_id);
            }

            // Clear relevant caches
            Cache::tags(['content', 'content.index'])->flush();

            return response()->json([
                'message' => 'Content created successfully',
                'data' => new ContentResource($content->load(['user.profile', 'community', 'media'])),
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'message' => 'Content creation failed',
                'error' => 'An error occurred while creating content.',
            ], 500);
        }
    }

    /**
     * Show specific content
     */
    public function show(Request $request, string $slug): JsonResponse
    {
        $content = Cache::remember(
            "content.show.{$slug}",
            self::CACHE_TTL,
            fn () => Content::where('slug', $slug)
                ->with(['user.profile', 'community', 'media', 'approvedComments' => function ($query) {
                    $query->limit(10)->orderBy('created_at', 'desc');
                }])
                ->first()
        );

        if (!$content) {
            return response()->json([
                'message' => 'Content not found',
            ], 404);
        }

        // Check if content is published or user has permission to view
        if (!$content->isPublished() && !Gate::allows('update', $content)) {
            return response()->json([
                'message' => 'Content not available',
            ], 403);
        }

        // Increment view count asynchronously
        if ($content->isPublished()) {
            UpdateContentStatistics::dispatch($content->id, 'view');
        }

        return response()->json([
            'data' => new ContentResource($content),
        ]);
    }

    /**
     * Update content
     */
    public function update(UpdateContentRequest $request, Content $content): JsonResponse
    {
        Gate::authorize('update', $content);

        try {
            DB::beginTransaction();

            $wasPublished = $content->isPublished();
            $oldCommunityId = $content->community_id;

            $content->update($request->validated());

            // Handle status changes
            if ($request->has('status')) {
                if ($request->status === 'published' && !$wasPublished) {
                    $content->publish();
                } elseif ($request->status !== 'published' && $wasPublished) {
                    $content->unpublish();
                }
            }

            // Process new media uploads
            if ($request->has('media_files')) {
                ProcessMediaUpload::dispatch($content, $request->media_files);
            }

            DB::commit();

            // Update statistics for old and new communities
            if ($oldCommunityId && $oldCommunityId !== $content->community_id) {
                UpdateContentStatistics::dispatch($oldCommunityId);
            }
            if ($content->community_id) {
                UpdateContentStatistics::dispatch($content->community_id);
            }

            // Clear caches
            $content->clearCache();
            Cache::tags(['content', 'content.index'])->flush();

            return response()->json([
                'message' => 'Content updated successfully',
                'data' => new ContentResource($content->load(['user.profile', 'community', 'media'])),
            ]);

        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'message' => 'Content update failed',
                'error' => 'An error occurred while updating content.',
            ], 500);
        }
    }

    /**
     * Delete content
     */
    public function destroy(Content $content): JsonResponse
    {
        Gate::authorize('delete', $content);

        $communityId = $content->community_id;

        $content->delete();

        // Update community statistics
        if ($communityId) {
            UpdateContentStatistics::dispatch($communityId);
        }

        // Clear caches
        $content->clearCache();
        Cache::tags(['content', 'content.index'])->flush();

        return response()->json([
            'message' => 'Content deleted successfully',
        ]);
    }

    /**
     * Get trending content
     */
    public function trending(Request $request): JsonResponse
    {
        $request->validate([
            'limit' => 'integer|min:1|max:50',
            'days' => 'integer|min:1|max:30',
            'type' => 'string|in:article,news,opinion,interview,video,podcast,photo',
            'country' => 'string|size:2',
        ]);

        $limit = $request->integer('limit', 20);
        $days = $request->integer('days', 7);
        $type = $request->string('type');
        $country = $request->string('country');

        $cacheKey = "content.trending." . md5(serialize($request->all()));

        $content = Cache::remember(
            $cacheKey,
            self::CACHE_TTL,
            function () use ($limit, $days, $type, $country) {
                $query = Content::query()
                    ->published()
                    ->where('published_at', '>=', now()->subDays($days))
                    ->withBasicRelations();

                if ($type->isNotEmpty()) {
                    $query->byType($type->toString());
                }

                if ($country->isNotEmpty()) {
                    $query->whereHas('user', function ($q) use ($country) {
                        $q->fromCountry($country->toString());
                    });
                }

                return $query->trending()
                             ->limit($limit)
                             ->get();
            }
        );

        return response()->json([
            'data' => ContentResource::collection($content),
            'meta' => [
                'count' => $content->count(),
                'period_days' => $days,
            ],
        ]);
    }

    /**
     * Get featured content
     */
    public function featured(Request $request): JsonResponse
    {
        $request->validate([
            'limit' => 'integer|min:1|max:50',
            'type' => 'string|in:article,news,opinion,interview,video,podcast,photo',
        ]);

        $limit = $request->integer('limit', 10);
        $type = $request->string('type');

        $cacheKey = "content.featured." . md5(serialize($request->all()));

        $content = Cache::remember(
            $cacheKey,
            self::CACHE_TTL,
            function () use ($limit, $type) {
                $query = Content::query()
                    ->published()
                    ->featured()
                    ->withBasicRelations();

                if ($type->isNotEmpty()) {
                    $query->byType($type->toString());
                }

                return $query->recent()
                             ->limit($limit)
                             ->get();
            }
        );

        return response()->json([
            'data' => ContentResource::collection($content),
        ]);
    }

    /**
     * Search content
     */
    public function search(Request $request): JsonResponse
    {
        $request->validate([
            'q' => 'required|string|min:2|max:255',
            'limit' => 'integer|min:1|max:50',
            'type' => 'string|in:article,news,opinion,interview,video,podcast,photo',
            'community_id' => 'integer|exists:communities,id',
            'tags' => 'array',
            'tags.*' => 'string|max:50',
        ]);

        $query = $request->string('q')->trim();
        $limit = $request->integer('limit', 20);
        $type = $request->string('type');
        $communityId = $request->integer('community_id');
        $tags = $request->array('tags');

        $cacheKey = "content.search." . md5($query . serialize($request->all()));

        $content = Cache::remember(
            $cacheKey,
            300, // 5 minutes
            function () use ($query, $limit, $type, $communityId, $tags) {
                $queryBuilder = Content::query()
                    ->published()
                    ->search($query->toString())
                    ->withBasicRelations();

                if ($type->isNotEmpty()) {
                    $queryBuilder->byType($type->toString());
                }

                if ($communityId) {
                    $queryBuilder->forCommunity($communityId);
                }

                if (!empty($tags)) {
                    $queryBuilder->withTags($tags);
                }

                return $queryBuilder
                    ->orderBy('published_at', 'desc')
                    ->limit($limit)
                    ->get();
            }
        );

        return response()->json([
            'data' => ContentResource::collection($content),
            'meta' => [
                'query' => $query->toString(),
                'count' => $content->count(),
                'limit' => $limit,
            ],
        ]);
    }

    /**
     * Like content
     */
    public function like(Request $request, Content $content): JsonResponse
    {
        if (!$content->isPublished()) {
            return response()->json([
                'message' => 'Content not available',
            ], 403);
        }

        // Queue the like increment for performance
        UpdateContentStatistics::dispatch($content->id, 'like');

        return response()->json([
            'message' => 'Content liked successfully',
            'data' => [
                'like_count' => $content->like_count + 1,
            ],
        ]);
    }

    /**
     * Share content
     */
    public function share(Request $request, Content $content): JsonResponse
    {
        if (!$content->isPublished()) {
            return response()->json([
                'message' => 'Content not available',
            ], 403);
        }

        // Queue the share increment for performance
        UpdateContentStatistics::dispatch($content->id, 'share');

        return response()->json([
            'message' => 'Content shared successfully',
            'data' => [
                'share_count' => $content->share_count + 1,
                'share_url' => url("/content/{$content->slug}"),
            ],
        ]);
    }
}
