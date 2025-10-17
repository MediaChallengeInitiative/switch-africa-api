<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Community Resource - Optimized for High Performance
 *
 * Handles community data with membership status and statistics
 */
class CommunityResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $membership = $this->getMembershipForUser($user);
        $isMember = $membership !== null;
        $canViewPrivate = $isMember || ($user && $user->isAdmin());

        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'avatar_url' => $this->avatar_url,
            'cover_image_url' => $this->cover_image_url,
            'is_public' => $this->is_public,
            'is_featured' => $this->is_featured,
            'category' => $this->category,
            'tags' => $this->tags ?? [],
            'country_focus' => $this->country_focus ?? [],

            // Membership information
            'membership_type' => $this->membership_type,
            'member_count' => $this->members_count,
            'content_count' => $this->content_count,
            'max_members' => $this->when($this->max_members, $this->max_members),

            // User's membership status
            'user_membership' => $this->when($user, fn() => [
                'is_member' => $isMember,
                'role' => $membership?->pivot?->role,
                'status' => $membership?->pivot?->status ?? 'not_member',
                'joined_at' => $membership?->pivot?->joined_at,
                'is_approved' => $membership?->pivot?->is_approved ?? false,
                'can_post' => $this->canUserPost($user),
                'can_moderate' => $this->canUserModerate($user),
                'can_admin' => $this->canUserAdmin($user),
            ]),

            // Community statistics
            'statistics' => [
                'active_members' => $this->getActiveMemberCount(),
                'posts_this_week' => $this->getPostsThisWeek(),
                'posts_this_month' => $this->getPostsThisMonth(),
                'engagement_rate' => $this->getEngagementRate(),
                'growth_rate' => $this->getGrowthRate(),
            ],

            // Recent activity (only for members or public communities)
            'recent_content' => $this->when(
                ($this->is_public || $canViewPrivate) && $this->relationLoaded('recentContent'),
                fn() => ContentResource::collection($this->recentContent->take(5))
            ),

            // Top contributors (only for members or public communities)
            'top_contributors' => $this->when(
                ($this->is_public || $canViewPrivate) && $this->relationLoaded('topContributors'),
                fn() => UserResource::collection($this->topContributors->take(5))
            ),

            // Moderators (only basic info for privacy)
            'moderators' => $this->when(
                $this->relationLoaded('moderators'),
                fn() => $this->moderators->map(fn($mod) => [
                    'id' => $mod->id,
                    'name' => $mod->name,
                    'display_name' => $mod->profile?->display_name ?? $mod->name,
                    'avatar_url' => $mod->avatar_url,
                    'is_verified' => $mod->profile?->is_verified ?? false,
                ])
            ),

            // Rules and guidelines
            'rules' => $this->when($this->rules, $this->rules),
            'guidelines' => $this->when($this->guidelines, $this->guidelines),

            // Social and contact information
            'website' => $this->website,
            'social_links' => $this->when($this->social_links, $this->social_links),
            'contact_email' => $this->when($canViewPrivate, $this->contact_email),

            // Timestamps
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,

            // Meta information
            'meta' => [
                'is_member' => $isMember,
                'member_role' => $membership?->pivot?->role,
                'can_join' => $this->canUserJoin($user),
                'requires_approval' => $this->membership_type === 'approval_required',
                'is_at_capacity' => $this->isAtCapacity(),
                'activity_level' => $this->getActivityLevel(),
                'member_growth' => $this->getMemberGrowthIndicator(),
                'content_quality' => $this->getContentQualityIndicator(),
            ],
        ];
    }

    /**
     * Get membership record for a specific user.
     */
    private function getMembershipForUser($user)
    {
        if (!$user || !$this->relationLoaded('members')) {
            return null;
        }

        return $this->members->where('id', $user->id)->first();
    }

    /**
     * Check if user can post in this community.
     */
    private function canUserPost($user): bool
    {
        if (!$user) return false;

        $membership = $this->getMembershipForUser($user);
        if (!$membership || !$membership->pivot->is_approved) {
            return false;
        }

        return in_array($membership->pivot->role, ['member', 'moderator', 'admin']);
    }

    /**
     * Check if user can moderate this community.
     */
    private function canUserModerate($user): bool
    {
        if (!$user) return false;

        $membership = $this->getMembershipForUser($user);
        if (!$membership || !$membership->pivot->is_approved) {
            return false;
        }

        return in_array($membership->pivot->role, ['moderator', 'admin']);
    }

    /**
     * Check if user can admin this community.
     */
    private function canUserAdmin($user): bool
    {
        if (!$user) return false;

        $membership = $this->getMembershipForUser($user);
        if (!$membership || !$membership->pivot->is_approved) {
            return false;
        }

        return $membership->pivot->role === 'admin';
    }

    /**
     * Check if user can join this community.
     */
    private function canUserJoin($user): bool
    {
        if (!$user) return false;
        if ($this->getMembershipForUser($user)) return false;
        if ($this->isAtCapacity()) return false;

        return true;
    }

    /**
     * Check if community is at member capacity.
     */
    private function isAtCapacity(): bool
    {
        return $this->max_members && $this->members_count >= $this->max_members;
    }

    /**
     * Get active member count (members active in last 30 days).
     */
    private function getActiveMemberCount(): int
    {
        return $this->members()
            ->wherePivot('is_approved', true)
            ->where('last_active_at', '>=', now()->subDays(30))
            ->count();
    }

    /**
     * Get posts count for this week.
     */
    private function getPostsThisWeek(): int
    {
        return $this->hasMany(Content::class)
            ->where('status', 'published')
            ->where('created_at', '>=', now()->startOfWeek())
            ->count();
    }

    /**
     * Get posts count for this month.
     */
    private function getPostsThisMonth(): int
    {
        return $this->hasMany(Content::class)
            ->where('status', 'published')
            ->where('created_at', '>=', now()->startOfMonth())
            ->count();
    }

    /**
     * Calculate engagement rate.
     */
    private function getEngagementRate(): float
    {
        $totalPosts = $this->content_count;
        if ($totalPosts === 0) return 0.0;

        $totalEngagement = $this->hasMany(Content::class)
            ->where('status', 'published')
            ->sum(\DB::raw('view_count + like_count + share_count'));

        $activeMembers = $this->getActiveMemberCount();
        if ($activeMembers === 0) return 0.0;

        return round(($totalEngagement / $activeMembers) / $totalPosts, 2);
    }

    /**
     * Calculate growth rate (members gained in last 30 days).
     */
    private function getGrowthRate(): float
    {
        $newMembers = $this->members()
            ->wherePivot('joined_at', '>=', now()->subDays(30))
            ->count();

        if ($this->members_count === 0) return 0.0;

        return round(($newMembers / $this->members_count) * 100, 2);
    }

    /**
     * Get activity level indicator.
     */
    private function getActivityLevel(): string
    {
        $postsThisWeek = $this->getPostsThisWeek();
        $memberCount = $this->members_count;

        if ($memberCount === 0) return 'inactive';

        $activityRatio = $postsThisWeek / $memberCount;

        return match (true) {
            $activityRatio >= 0.1 => 'very_active',
            $activityRatio >= 0.05 => 'active',
            $activityRatio >= 0.02 => 'moderate',
            $activityRatio > 0 => 'low',
            default => 'inactive',
        };
    }

    /**
     * Get member growth indicator.
     */
    private function getMemberGrowthIndicator(): string
    {
        $growthRate = $this->getGrowthRate();

        return match (true) {
            $growthRate >= 20 => 'rapid',
            $growthRate >= 10 => 'fast',
            $growthRate >= 5 => 'steady',
            $growthRate > 0 => 'slow',
            default => 'stagnant',
        };
    }

    /**
     * Get content quality indicator.
     */
    private function getContentQualityIndicator(): string
    {
        $avgEngagement = $this->getEngagementRate();

        return match (true) {
            $avgEngagement >= 10 => 'excellent',
            $avgEngagement >= 5 => 'good',
            $avgEngagement >= 2 => 'fair',
            $avgEngagement > 0 => 'basic',
            default => 'needs_improvement',
        };
    }

    /**
     * Get additional data that should be wrapped under "meta".
     */
    public function with(Request $request): array
    {
        return [
            'links' => [
                'self' => route('api.v1.communities.show', $this->slug),
                'join' => $this->when(
                    $this->canUserJoin($request->user()),
                    fn() => route('api.v1.communities.join', $this->id)
                ),
                'content' => route('api.v1.content.index', ['community_id' => $this->id]),
                'members' => route('api.v1.communities.members', $this->id),
            ],
        ];
    }
}
