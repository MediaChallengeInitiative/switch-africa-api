<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Comment Resource - Optimized for High Performance
 *
 * Handles comment data with nested replies and moderation status
 */
class CommentResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $isAuthor = $user && $user->id === $this->user_id;
        $canModerate = $user && ($user->isAdmin() || $this->content?->user_id === $user->id);

        return [
            'id' => $this->id,
            'body' => $this->body,
            'status' => $this->when($isAuthor || $canModerate, $this->status),
            'is_pinned' => $this->is_pinned ?? false,
            'like_count' => $this->like_count ?? 0,
            'reply_count' => $this->replies_count ?? 0,

            // Author information
            'user' => [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'display_name' => $this->user->profile?->display_name ?? $this->user->name,
                'avatar_url' => $this->user->avatar_url,
                'is_verified' => $this->user->profile?->is_verified ?? false,
                'country_code' => $this->user->country_code,
            ],

            // Content reference
            'content' => $this->when(
                $this->relationLoaded('content'),
                fn() => [
                    'id' => $this->content->id,
                    'title' => $this->content->title,
                    'slug' => $this->content->slug,
                ]
            ),

            // Parent comment (for replies)
            'parent' => $this->when(
                $this->parent_id && $this->relationLoaded('parent'),
                fn() => [
                    'id' => $this->parent->id,
                    'author' => $this->parent->user->name,
                    'excerpt' => substr($this->parent->body, 0, 100) . '...',
                ]
            ),

            // Nested replies (limited to prevent deep nesting)
            'replies' => $this->when(
                $this->relationLoaded('replies') && $this->replies->isNotEmpty(),
                fn() => CommentResource::collection($this->replies->take(3))
            ),

            // User interactions (only if authenticated)
            'user_interactions' => $this->when($user, fn() => [
                'has_liked' => $user->hasLiked($this->resource),
                'can_reply' => true, // Most comments allow replies
                'can_edit' => $isAuthor && $this->created_at->gt(now()->subHours(24)),
                'can_delete' => $isAuthor || $canModerate,
                'can_report' => $user->id !== $this->user_id,
            ]),

            // Moderation information (only for moderators)
            'moderation' => $this->when($canModerate, fn() => [
                'reports_count' => $this->reports_count ?? 0,
                'moderation_notes' => $this->moderation_notes,
                'moderated_by' => $this->when($this->moderated_by, [
                    'id' => $this->moderatedBy?->id,
                    'name' => $this->moderatedBy?->name,
                ]),
                'moderated_at' => $this->moderated_at,
            ]),

            // Timestamps
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'edited_at' => $this->when($this->updated_at->gt($this->created_at), $this->updated_at),

            // Computed fields
            'created_for_humans' => $this->created_at->diffForHumans(),
            'is_edited' => $this->updated_at->gt($this->created_at),
            'is_recent' => $this->created_at->gt(now()->subHours(24)),

            // Meta information
            'meta' => [
                'is_author' => $isAuthor,
                'is_approved' => $this->status === 'approved',
                'is_reply' => !is_null($this->parent_id),
                'has_replies' => ($this->replies_count ?? 0) > 0,
                'word_count' => str_word_count($this->body),
                'character_count' => strlen($this->body),
                'depth_level' => $this->getDepthLevel(),
                'sentiment' => $this->metadata['sentiment'] ?? null,
            ],
        ];
    }

    /**
     * Calculate the depth level of nested comments.
     */
    private function getDepthLevel(): int
    {
        $depth = 0;
        $current = $this;

        while ($current->parent_id && $depth < 10) { // Prevent infinite loops
            $depth++;
            $current = $current->parent;
            if (!$current) break;
        }

        return $depth;
    }

    /**
     * Get additional data that should be wrapped under "meta".
     */
    public function with(Request $request): array
    {
        return [
            'links' => [
                'self' => route('api.v1.comments.show', $this->id),
                'content' => route('api.v1.content.show', $this->content->slug),
                'replies' => route('api.v1.comments.replies', $this->id),
                'like' => $this->when(
                    $request->user(),
                    fn() => route('api.v1.comments.like', $this->id)
                ),
            ],
        ];
    }
}