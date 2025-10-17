<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * User Resource - Optimized for High Performance
 *
 * Handles user data serialization with conditional loading and privacy controls
 */
class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $isOwner = $user && $user->id === $this->id;
        $isPublicProfile = $this->profile?->is_public ?? false;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->when($isOwner, $this->email),
            'phone' => $this->when($isOwner, $this->phone),
            'avatar_url' => $this->avatar_url,
            'country_code' => $this->country_code,
            'language' => $this->language,
            'timezone' => $this->when($isOwner, $this->timezone),
            'is_active' => $this->is_active,
            'last_active_at' => $this->when($isPublicProfile || $isOwner, $this->last_active_at),
            'email_verified_at' => $this->when($isOwner, $this->email_verified_at),

            // Profile information
            'profile' => $this->when(
                $this->relationLoaded('profile') && ($isPublicProfile || $isOwner),
                fn() => new ProfileResource($this->profile)
            ),

            // Communities (only show public communities or if owner)
            'communities' => $this->when(
                $this->relationLoaded('communities'),
                fn() => CommunityResource::collection(
                    $isOwner
                        ? $this->communities
                        : $this->communities->where('is_public', true)
                )->additional([
                    'meta' => [
                        'total' => $isOwner ? $this->communities->count() : $this->communities->where('is_public', true)->count(),
                    ]
                ])
            ),

            // Published content preview
            'published_content' => $this->when(
                $this->relationLoaded('publishedContent'),
                fn() => ContentResource::collection($this->publishedContent)->additional([
                    'meta' => [
                        'total' => $this->publishedContent()->count(),
                        'total_views' => $this->publishedContent()->sum('view_count'),
                        'total_likes' => $this->publishedContent()->sum('like_count'),
                    ]
                ])
            ),

            // Statistics (only for owner)
            'statistics' => $this->when($isOwner && method_exists($this, 'getStats'), fn() => $this->getStats()),

            // Timestamps
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,

            // Additional metadata
            'meta' => [
                'is_owner' => $isOwner,
                'is_public_profile' => $isPublicProfile,
                'profile_completion' => $this->when(
                    $this->relationLoaded('profile'),
                    fn() => $this->profile?->completion_percentage ?? 0
                ),
                'member_since' => $this->created_at->format('Y-m-d'),
                'display_name' => $this->profile?->display_name ?? $this->name,
                'is_verified' => $this->profile?->is_verified ?? false,
            ],
        ];
    }

    /**
     * Get additional data that should be wrapped under "meta".
     */
    public function with(Request $request): array
    {
        return [
            'links' => [
                'self' => route('api.v1.users.show', $this->id),
                'profile' => $this->when(
                    $this->profile?->is_public || $request->user()?->id === $this->id,
                    route('api.v1.users.show', $this->id)
                ),
            ],
        ];
    }
}