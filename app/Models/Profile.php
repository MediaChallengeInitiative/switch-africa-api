<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Profile Model - Extended User Information
 *
 * @property int $id
 * @property int $user_id
 * @property string|null $display_name
 * @property string|null $bio
 * @property string|null $location
 * @property string|null $website
 * @property string|null $avatar_url
 * @property array|null $social_links
 * @property \Carbon\Carbon|null $date_of_birth
 * @property string|null $gender
 * @property string $preferred_language
 * @property string $role
 * @property array $notification_preferences
 * @property array|null $skills
 * @property string|null $occupation
 * @property string|null $education
 * @property string|null $company
 * @property bool $is_verified
 * @property bool $is_public
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 */
class Profile extends Model
{
    use HasFactory;

    /**
     * Cache TTL for profile data (10 minutes)
     */
    public const CACHE_TTL = 600;

    /**
     * Available user roles
     */
    public const ROLES = ['user', 'moderator', 'admin'];

    /**
     * Available genders
     */
    public const GENDERS = ['male', 'female', 'other', 'prefer_not_to_say'];

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'user_id',
        'display_name',
        'bio',
        'location',
        'website',
        'avatar_url',
        'social_links',
        'date_of_birth',
        'gender',
        'preferred_language',
        'role',
        'notification_preferences',
        'skills',
        'occupation',
        'education',
        'company',
        'is_verified',
        'is_public',
    ];

    /**
     * The attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'user_id' => 'integer',
            'social_links' => 'array',
            'date_of_birth' => 'date',
            'notification_preferences' => 'array',
            'skills' => 'array',
            'is_verified' => 'boolean',
            'is_public' => 'boolean',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /**
     * Boot the model.
     */
    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (Profile $profile): void {
            $profile->role = $profile->role ?? 'user';
            $profile->preferred_language = $profile->preferred_language ?? 'en';
            $profile->notification_preferences = $profile->notification_preferences ?? [
                'email_notifications' => true,
                'push_notifications' => true,
                'community_updates' => true,
                'content_recommendations' => true,
                'marketing_emails' => false,
            ];
            $profile->is_public = $profile->is_public ?? true;
        });

        static::updated(function (Profile $profile): void {
            Cache::forget("profile.{$profile->id}");
            Cache::forget("user.profile.{$profile->user_id}");
        });

        static::deleted(function (Profile $profile): void {
            Cache::forget("profile.{$profile->id}");
            Cache::forget("user.profile.{$profile->user_id}");
        });
    }

    /**
     * Get the user that owns the profile.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // Scopes for optimized queries

    /**
     * Scope to get public profiles only.
     */
    public function scopePublic(Builder $query): Builder
    {
        return $query->where('is_public', true);
    }

    /**
     * Scope to get verified profiles only.
     */
    public function scopeVerified(Builder $query): Builder
    {
        return $query->where('is_verified', true);
    }

    /**
     * Scope to get profiles by role.
     */
    public function scopeWithRole(Builder $query, string $role): Builder
    {
        return $query->where('role', $role);
    }

    /**
     * Scope to get profiles by location.
     */
    public function scopeFromLocation(Builder $query, string $location): Builder
    {
        return $query->where('location', 'like', "%{$location}%");
    }

    /**
     * Scope to get profiles with specific skills.
     */
    public function scopeWithSkills(Builder $query, array $skills): Builder
    {
        return $query->where(function ($q) use ($skills) {
            foreach ($skills as $skill) {
                $q->orWhereJsonContains('skills', $skill);
            }
        });
    }

    /**
     * Scope to include user data.
     */
    public function scopeWithUser(Builder $query): Builder
    {
        return $query->with('user:id,name,email,created_at');
    }

    // Attribute mutators and accessors

    /**
     * Get the profile's display name with fallback.
     */
    protected function displayName(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): string => $value ?? $this->user?->name ?? 'Anonymous User',
        );
    }

    /**
     * Get the profile's bio with length limit.
     */
    protected function bio(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value): ?string => $value ? Str::limit($value, 500) : null,
        );
    }

    /**
     * Normalize website URL.
     */
    protected function website(): Attribute
    {
        return Attribute::make(
            set: function (?string $value): ?string {
                if (!$value) {
                    return null;
                }

                $value = trim($value);
                if (!str_starts_with($value, 'http://') && !str_starts_with($value, 'https://')) {
                    $value = 'https://' . $value;
                }

                return filter_var($value, FILTER_VALIDATE_URL) ? $value : null;
            },
        );
    }

    /**
     * Get age from date of birth.
     */
    protected function age(): Attribute
    {
        return Attribute::make(
            get: fn (): ?int => $this->date_of_birth?->age,
        );
    }

    /**
     * Get avatar URL with fallback.
     */
    protected function avatarUrl(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): string => $value ?? '/default-avatar.png',
        );
    }

    // Helper methods

    /**
     * Check if profile is complete.
     */
    public function isComplete(): bool
    {
        return !empty($this->display_name) &&
               !empty($this->bio) &&
               !empty($this->location) &&
               $this->avatar_url !== '/default-avatar.png';
    }

    /**
     * Get completion percentage.
     */
    public function getCompletionPercentage(): int
    {
        $fields = [
            'display_name',
            'bio',
            'location',
            'avatar_url',
            'date_of_birth',
            'occupation',
            'skills',
        ];

        $completed = 0;
        foreach ($fields as $field) {
            if (!empty($this->$field) && ($field !== 'avatar_url' || $this->avatar_url !== '/default-avatar.png')) {
                $completed++;
            }
        }

        return (int) round(($completed / count($fields)) * 100);
    }

    /**
     * Add a skill to the profile.
     */
    public function addSkill(string $skill): void
    {
        $skills = $this->skills ?? [];
        $skill = trim(strtolower($skill));

        if (!in_array($skill, $skills)) {
            $skills[] = $skill;
            $this->update(['skills' => $skills]);
        }
    }

    /**
     * Remove a skill from the profile.
     */
    public function removeSkill(string $skill): void
    {
        $skills = $this->skills ?? [];
        $skill = trim(strtolower($skill));

        $skills = array_filter($skills, fn ($s) => $s !== $skill);
        $this->update(['skills' => array_values($skills)]);
    }

    /**
     * Update notification preferences.
     */
    public function updateNotificationPreferences(array $preferences): void
    {
        $current = $this->notification_preferences ?? [];
        $updated = array_merge($current, $preferences);

        $this->update(['notification_preferences' => $updated]);
    }

    /**
     * Check if user has specific notification preference enabled.
     */
    public function hasNotificationEnabled(string $type): bool
    {
        return $this->notification_preferences[$type] ?? false;
    }

    /**
     * Get social link by platform.
     */
    public function getSocialLink(string $platform): ?string
    {
        return $this->social_links[$platform] ?? null;
    }

    /**
     * Add or update social link.
     */
    public function setSocialLink(string $platform, string $url): void
    {
        $links = $this->social_links ?? [];
        $links[$platform] = $url;
        $this->update(['social_links' => $links]);
    }

    /**
     * Remove social link.
     */
    public function removeSocialLink(string $platform): void
    {
        $links = $this->social_links ?? [];
        unset($links[$platform]);
        $this->update(['social_links' => $links]);
    }

    /**
     * Get profile statistics with caching.
     */
    public function getStats(): array
    {
        return Cache::remember(
            "profile.stats.{$this->id}",
            self::CACHE_TTL,
            fn () => [
                'completion_percentage' => $this->getCompletionPercentage(),
                'skills_count' => count($this->skills ?? []),
                'social_links_count' => count($this->social_links ?? []),
                'is_complete' => $this->isComplete(),
            ]
        );
    }

    /**
     * Clear profile cache.
     */
    public function clearCache(): void
    {
        Cache::forget("profile.{$this->id}");
        Cache::forget("profile.stats.{$this->id}");
        Cache::forget("user.profile.{$this->user_id}");
    }
}