<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\HasApiTokens;

/**
 * User Model - Optimized for High Performance
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property string $password
 * @property string|null $avatar_url
 * @property string|null $timezone
 * @property bool $is_active
 * @property \Carbon\Carbon $email_verified_at
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 * @property \Carbon\Carbon|null $deleted_at
 */
class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    /**
     * Cache TTL for user data (5 minutes)
     */
    public const CACHE_TTL = 300;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
        'avatar_url',
        'timezone',
        'is_active',
        'country_code',
        'language',
        'last_active_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_active_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    /**
     * Boot the model.
     */
    protected static function boot(): void
    {
        parent::boot();

        static::updated(function (User $user): void {
            Cache::forget("user.{$user->id}");
            Cache::forget("user.profile.{$user->id}");
        });

        static::deleted(function (User $user): void {
            Cache::forget("user.{$user->id}");
            Cache::forget("user.profile.{$user->id}");
        });
    }

    /**
     * Get the user's profile with caching.
     */
    public function profile(): HasOne
    {
        return $this->hasOne(Profile::class);
    }

    /**
     * Get the user's cached profile.
     */
    public function getCachedProfile(): ?Profile
    {
        return Cache::remember(
            "user.profile.{$this->id}",
            self::CACHE_TTL,
            fn () => $this->profile
        );
    }

    /**
     * Get user's content.
     */
    public function content(): HasMany
    {
        return $this->hasMany(Content::class)
            ->orderBy('created_at', 'desc');
    }

    /**
     * Get user's published content only.
     */
    public function publishedContent(): HasMany
    {
        return $this->hasMany(Content::class)
            ->where('status', 'published')
            ->orderBy('created_at', 'desc');
    }

    /**
     * Get user's communities with role information.
     */
    public function communities(): BelongsToMany
    {
        return $this->belongsToMany(Community::class, 'community_members')
            ->withPivot(['role', 'is_approved', 'joined_at'])
            ->withTimestamps()
            ->wherePivot('is_approved', true);
    }

    /**
     * Get user's community memberships (including pending).
     */
    public function communityMemberships(): HasMany
    {
        return $this->hasMany(CommunityMember::class);
    }

    /**
     * Get user's notifications.
     */
    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class)
            ->orderBy('created_at', 'desc');
    }

    /**
     * Get user's unread notifications.
     */
    public function unreadNotifications(): HasMany
    {
        return $this->hasMany(Notification::class)
            ->where('read_at', null)
            ->orderBy('created_at', 'desc');
    }

    /**
     * Get user's payments.
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)
            ->orderBy('created_at', 'desc');
    }

    /**
     * Get user's media uploads.
     */
    public function media(): HasMany
    {
        return $this->hasMany(Media::class)
            ->orderBy('created_at', 'desc');
    }

    // Scopes for optimized queries

    /**
     * Scope to get only active users.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope to get users by email.
     */
    public function scopeWithEmail(Builder $query, string $email): Builder
    {
        return $query->where('email', $email);
    }

    /**
     * Scope to get users by phone.
     */
    public function scopeWithPhone(Builder $query, string $phone): Builder
    {
        return $query->where('phone', $phone);
    }

    /**
     * Scope to get users from specific country.
     */
    public function scopeFromCountry(Builder $query, string $countryCode): Builder
    {
        return $query->where('country_code', $countryCode);
    }

    /**
     * Scope to get recently active users.
     */
    public function scopeRecentlyActive(Builder $query, int $hours = 24): Builder
    {
        return $query->where('last_active_at', '>=', now()->subHours($hours));
    }

    /**
     * Scope to include profile data.
     */
    public function scopeWithProfile(Builder $query): Builder
    {
        return $query->with('profile');
    }

    /**
     * Scope to include basic relationships for API responses.
     */
    public function scopeWithBasicRelations(Builder $query): Builder
    {
        return $query->with([
            'profile:id,user_id,bio,avatar_url',
        ]);
    }

    // Attribute mutators and accessors

    /**
     * Get the user's full name with profile display name fallback.
     */
    protected function displayName(): Attribute
    {
        return Attribute::make(
            get: fn (): string => $this->profile?->display_name ?? $this->name,
        );
    }

    /**
     * Get the user's avatar URL with fallback.
     */
    protected function avatarUrl(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): string => $value ?? $this->profile?->avatar_url ?? '/default-avatar.png',
        );
    }

    /**
     * Normalize email to lowercase.
     */
    protected function email(): Attribute
    {
        return Attribute::make(
            set: fn (string $value): string => strtolower(trim($value)),
        );
    }

    /**
     * Normalize phone number.
     */
    protected function phone(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value): ?string => $value ? preg_replace('/[^\d+]/', '', $value) : null,
        );
    }

    // Helper methods

    /**
     * Check if user is an admin.
     */
    public function isAdmin(): bool
    {
        return $this->profile?->role === 'admin';
    }

    /**
     * Check if user is a moderator.
     */
    public function isModerator(): bool
    {
        return in_array($this->profile?->role, ['admin', 'moderator']);
    }

    /**
     * Check if user can publish content.
     */
    public function canPublish(): bool
    {
        return $this->is_active && $this->email_verified_at !== null;
    }

    /**
     * Mark user as active (update last_active_at).
     */
    public function markAsActive(): void
    {
        $this->updateQuietly(['last_active_at' => now()]);
    }

    /**
     * Get user statistics with caching.
     */
    public function getStats(): array
    {
        return Cache::remember(
            "user.stats.{$this->id}",
            self::CACHE_TTL,
            fn () => [
                'content_count' => $this->content()->count(),
                'published_content_count' => $this->publishedContent()->count(),
                'communities_count' => $this->communities()->count(),
                'unread_notifications_count' => $this->unreadNotifications()->count(),
            ]
        );
    }

    /**
     * Clear user's cache.
     */
    public function clearCache(): void
    {
        Cache::forget("user.{$this->id}");
        Cache::forget("user.profile.{$this->id}");
        Cache::forget("user.stats.{$this->id}");
    }
}
