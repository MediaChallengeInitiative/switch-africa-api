<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Content Resource - Optimized for High Performance
 *
 * Handles content serialization with engagement metrics and conditional loading
 */
class ContentResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $isAuthor = $user && $user->id === $this->user_id;
        $canViewDraft = $isAuthor || ($user && $user->isAdmin());

        return [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'excerpt' => $this->excerpt,
            'body' => $this->when(
                $this->status === 'published' || $canViewDraft,
                $this->body
            ),
            'type' => $this->type,
            'status' => $this->when($isAuthor, $this->status),
            'is_featured' => $this->is_featured,
            'is_premium' => $this->is_premium,
            'featured_image_url' => $this->featured_image_url,
            'source_url' => $this->source_url,
            'tags' => $this->tags ?? [],

            // Engagement metrics
            'view_count' => $this->view_count,
            'like_count' => $this->like_count,
            'share_count' => $this->share_count,
            'comment_count' => $this->when(
                $this->relationLoaded('comments'),
                fn() => $this->comments()->where('status', 'approved')->count()
            ),

            // Author information
            'user' => new UserResource($this->whenLoaded('user')),
            'author' => $this->when(
                $this->relationLoaded('user'),
                fn() => [
                    'id' => $this->user->id,
                    'name' => $this->user->name,
                    'display_name' => $this->user->profile?->display_name ?? $this->user->name,
                    'avatar_url' => $this->user->avatar_url,
                    'is_verified' => $this->user->profile?->is_verified ?? false,
                    'country_code' => $this->user->country_code,
                ]
            ),

            // Community information
            'community' => new CommunityResource($this->whenLoaded('community')),

            // Media attachments
            'media' => MediaResource::collection($this->whenLoaded('media')),

            // Comments preview (latest 3)
            'recent_comments' => $this->when(
                $this->relationLoaded('approvedComments'),
                fn() => CommentResource::collection($this->approvedComments->take(3))
            ),

            // Metadata
            'metadata' => $this->when($this->metadata, $this->metadata),
            'reading_time' => $this->metadata['reading_time'] ?? null,
            'language' => $this->metadata['language'] ?? 'en',
            'location' => $this->metadata['location'] ?? null,

            // Timestamps
            'published_at' => $this->published_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,

            // Computed fields
            'published_date' => $this->when(
                $this->published_at,
                fn() => $this->published_at->format('Y-m-d')
            ),
            'published_for_humans' => $this->when(
                $this->published_at,
                fn() => $this->published_at->diffForHumans()
            ),
            'estimated_read_time' => $this->getEstimatedReadTime(),
            'engagement_score' => $this->getEngagementScore(),
            'trending_score' => $this->when(
                method_exists($this, 'getTrendingScore'),
                fn() => $this->getTrendingScore()
            ),

            // User interaction (only if authenticated)
            'user_interactions' => $this->when($user, fn() => [
                'has_liked' => $user->hasLiked($this->resource),
                'has_bookmarked' => $user->hasBookmarked($this->resource),
                'can_edit' => $user->can('update', $this->resource),
                'can_delete' => $user->can('delete', $this->resource),
            ]),

            // Meta information
            'meta' => [
                'is_author' => $isAuthor,
                'is_published' => $this->status === 'published',
                'can_view_full' => $this->status === 'published' || $canViewDraft,
                'word_count' => str_word_count(strip_tags($this->body ?? '')),
                'character_count' => strlen(strip_tags($this->body ?? '')),
                'has_media' => $this->relationLoaded('media') && $this->media->isNotEmpty(),
                'media_count' => $this->relationLoaded('media') ? $this->media->count() : 0,
                'content_warnings' => $this->getContentWarnings(),
                'accessibility' => $this->getAccessibilityInfo(),
            ],
        ];
    }

    /**
     * Get estimated reading time in minutes.
     */
    private function getEstimatedReadTime(): int
    {
        if ($this->metadata && isset($this->metadata['reading_time'])) {
            return (int) $this->metadata['reading_time'];
        }

        $wordCount = str_word_count(strip_tags($this->body ?? ''));
        return max(1, round($wordCount / 200)); // Average 200 words per minute
    }

    /**
     * Get engagement score based on interactions.
     */
    private function getEngagementScore(): float
    {
        $views = $this->view_count ?? 0;
        $likes = $this->like_count ?? 0;
        $shares = $this->share_count ?? 0;
        $comments = $this->relationLoaded('comments')
            ? $this->comments()->where('status', 'approved')->count()
            : 0;

        if ($views === 0) {
            return 0.0;
        }

        // Calculate engagement rate
        $interactions = $likes + ($shares * 2) + ($comments * 3); // Weight different interactions
        return round(($interactions / $views) * 100, 2);
    }

    /**
     * Get content warnings if any.
     */
    private function getContentWarnings(): array
    {
        $warnings = [];

        if ($this->is_premium) {
            $warnings[] = 'premium_content';
        }

        if ($this->metadata && isset($this->metadata['content_warnings'])) {
            $warnings = array_merge($warnings, $this->metadata['content_warnings']);
        }

        return $warnings;
    }

    /**
     * Get accessibility information.
     */
    private function getAccessibilityInfo(): array
    {
        return [
            'has_alt_text' => $this->relationLoaded('media') &&
                $this->media->every(fn($media) => !empty($media->alt_text)),
            'has_captions' => $this->relationLoaded('media') &&
                $this->media->where('type', 'video')->every(fn($media) => !empty($media->caption)),
            'reading_level' => $this->metadata['reading_level'] ?? 'general',
            'language' => $this->metadata['language'] ?? 'en',
        ];
    }

    /**
     * Get additional data that should be wrapped under "meta".
     */
    public function with(Request $request): array
    {
        return [
            'links' => [
                'self' => route('api.v1.content.show', $this->slug),
                'author' => $this->when(
                    $this->relationLoaded('user'),
                    fn() => route('api.v1.users.show', $this->user->id)
                ),
                'community' => $this->when(
                    $this->community_id,
                    fn() => route('api.v1.communities.show', $this->community_id)
                ),
                'share' => url("/content/{$this->slug}"),
                'edit' => $this->when(
                    $request->user()?->can('update', $this->resource),
                    fn() => route('api.v1.content.edit', $this->id)
                ),
            ],
        ];
    }
}
