<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Profile Resource - Optimized for High Performance
 *
 * Handles user profile data with privacy controls and computed fields
 */
class ProfileResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $isOwner = $user && $user->id === $this->user_id;

        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'display_name' => $this->display_name,
            'bio' => $this->bio,
            'location' => $this->location,
            'website' => $this->website,
            'avatar_url' => $this->avatar_url,
            'cover_image_url' => $this->cover_image_url,
            'date_of_birth' => $this->when($isOwner || $this->show_age, $this->date_of_birth),
            'gender' => $this->when($isOwner || $this->show_gender, $this->gender),
            'occupation' => $this->occupation,
            'education' => $this->education,
            'company' => $this->company,
            'skills' => $this->skills ?? [],
            'languages' => $this->languages ?? [],
            'social_links' => $this->when($this->social_links, $this->social_links),
            'is_public' => $this->is_public,
            'is_verified' => $this->is_verified,
            'verified_at' => $this->when($this->is_verified, $this->verified_at),
            'completion_percentage' => $this->completion_percentage,
            'preferred_language' => $this->when($isOwner, $this->preferred_language),
            'notification_preferences' => $this->when($isOwner, $this->notification_preferences ?? []),

            // Computed fields
            'age' => $this->when(
                ($isOwner || $this->show_age) && $this->date_of_birth,
                fn() => now()->diffInYears($this->date_of_birth)
            ),
            'member_for' => $this->when(
                $this->user?->created_at,
                fn() => $this->user->created_at->diffForHumans()
            ),
            'skills_count' => is_array($this->skills) ? count($this->skills) : 0,
            'languages_count' => is_array($this->languages) ? count($this->languages) : 0,

            // Statistics (only for owner or public profiles)
            'statistics' => $this->when(
                ($isOwner || $this->is_public) && method_exists($this, 'getStats'),
                fn() => $this->getStats()
            ),

            // Timestamps
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,

            // Meta information
            'meta' => [
                'is_owner' => $isOwner,
                'profile_strength' => $this->getProfileStrength(),
                'completion_status' => $this->getCompletionStatus(),
                'verification_status' => $this->getVerificationStatus(),
                'privacy_level' => $this->getPrivacyLevel(),
            ],
        ];
    }

    /**
     * Get profile strength indicator.
     */
    private function getProfileStrength(): string
    {
        $percentage = $this->completion_percentage;

        return match (true) {
            $percentage >= 90 => 'excellent',
            $percentage >= 70 => 'good',
            $percentage >= 50 => 'fair',
            $percentage >= 30 => 'basic',
            default => 'incomplete',
        };
    }

    /**
     * Get completion status.
     */
    private function getCompletionStatus(): array
    {
        $completed = [];
        $pending = [];

        $fields = [
            'display_name' => $this->display_name,
            'bio' => $this->bio,
            'location' => $this->location,
            'occupation' => $this->occupation,
            'avatar_url' => $this->avatar_url,
            'skills' => !empty($this->skills),
            'social_links' => !empty($this->social_links),
        ];

        foreach ($fields as $field => $value) {
            if ($value) {
                $completed[] = $field;
            } else {
                $pending[] = $field;
            }
        }

        return [
            'completed' => $completed,
            'pending' => $pending,
            'completed_count' => count($completed),
            'total_fields' => count($fields),
        ];
    }

    /**
     * Get verification status.
     */
    private function getVerificationStatus(): array
    {
        return [
            'is_verified' => $this->is_verified,
            'verified_at' => $this->verified_at,
            'verification_type' => $this->verification_type ?? null,
            'can_request_verification' => !$this->is_verified && $this->completion_percentage >= 80,
        ];
    }

    /**
     * Get privacy level.
     */
    private function getPrivacyLevel(): string
    {
        if ($this->is_public) {
            return $this->show_age && $this->show_gender ? 'open' : 'public';
        }

        return 'private';
    }

    /**
     * Get additional data that should be wrapped under "meta".
     */
    public function with(Request $request): array
    {
        return [
            'links' => [
                'user' => route('api.v1.users.show', $this->user_id),
                'avatar' => $this->avatar_url,
                'cover' => $this->cover_image_url,
            ],
        ];
    }
}
