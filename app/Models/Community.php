<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Community Model - Social Newsroom Communities
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property string|null $avatar_url
 * @property string|null $cover_url
 * @property bool $is_public
 * @property bool $requires_approval
 * @property bool $is_featured
 * @property int $created_by
 * @property array|null $rules
 * @property array|null $tags
 * @property string|null $category
 * @property int $members_count
 * @property int $content_count
 * @property \Carbon\Carbon|null $last_activity_at
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 * @property \Carbon\Carbon|null $deleted_at
 */
class Community extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * Cache TTL for community data (5 minutes)
     */
    public const CACHE_TTL = 300;

    /**
     * Available community categories
     */
    public const CATEGORIES = [
        'news', 'politics', 'technology', 'business', 'sports',
        'entertainment', 'health', 'education', 'science', 'culture',
        'environment', 'agriculture', 'youth'
    ];

    /**
     * Available member roles
     */
    public const MEMBER_ROLES = ['member', 'moderator', 'admin'];

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'name',
        'slug',
        'description',
        'avatar_url',
        'cover_url',
        'is_public',
        'requires_approval',
        'is_featured',
        'created_by',
        'rules',
        'tags',
        'category',
        'members_count',
        'content_count',
        'last_activity_at',
    ];

    /**
     * The attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'is_public' => 'boolean',
            'requires_approval' => 'boolean',
            'is_featured' => 'boolean',
            'created_by' => 'integer',
            'rules' => 'array',
            'tags' => 'array',
            'members_count' => 'integer',
            'content_count' => 'integer',
            'last_activity_at' => 'datetime',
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

        static::creating(function (Community $community): void {
            if (empty($community->slug)) {
                $community->slug = Str::slug($community->name);
            }
            $community->members_count = $community->members_count ?? 0;
            $community->content_count = $community->content_count ?? 0;
            $community->last_activity_at = $community->last_activity_at ?? now();
        });

        static::updating(function (Community $community): void {
            if ($community->isDirty('name') && empty($community->slug)) {
                $community->slug = Str::slug($community->name);
            }
        });

        static::updated(function (Community $community): void {
            Cache::forget("community.{$community->id}");
            Cache::forget("community.slug.{$community->slug}");
            Cache::forget("community.stats.{$community->id}");
        });

        static::deleted(function (Community $community): void {
            Cache::forget("community.{$community->id}");
            Cache::forget("community.slug.{$community->slug}");
            Cache::forget("community.stats.{$community->id}");
        });
    }

    /**
     * Get the user who created the community.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get approved community members.
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'community_members')
            ->withPivot(['role', 'is_approved', 'joined_at'])
            ->withTimestamps()
            ->wherePivot('is_approved', true);
    }

    /**
     * Get all community memberships (including pending).
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(CommunityMember::class);
    }

    /**
     * Get pending membership requests.
     */
    public function pendingMemberships(): HasMany
    {
        return $this->hasMany(CommunityMember::class)
            ->where('is_approved', false);
    }

    /**
     * Get community moderators.
     */
    public function moderators(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'community_members')
            ->withPivot(['role', 'is_approved', 'joined_at'])
            ->withTimestamps()
            ->wherePivot('is_approved', true)
            ->wherePivotIn('role', ['moderator', 'admin']);
    }

    /**
     * Get community admins.
     */
    public function admins(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'community_members')
            ->withPivot(['role', 'is_approved', 'joined_at'])
            ->withTimestamps()
            ->wherePivot('is_approved', true)
            ->wherePivot('role', 'admin');
    }

    /**
     * Get community content.
     */
    public function content(): HasMany
    {
        return $this->hasMany(Content::class)
            ->orderBy('created_at', 'desc');
    }

    /**
     * Get published community content.
     */
    public function publishedContent(): HasMany
    {
        return $this->hasMany(Content::class)
            ->where('status', 'published')
            ->orderBy('created_at', 'desc');
    }

    /**
     * Get recent community content.
     */
    public function recentContent(): HasMany
    {
        return $this->hasMany(Content::class)
            ->where('status', 'published')
            ->where('created_at', '>=', now()->subDays(7))
            ->orderBy('created_at', 'desc');
    }

    // Scopes for optimized queries

    /**
     * Scope to get public communities only.
     */
    public function scopePublic(Builder $query): Builder
    {
        return $query->where('is_public', true);
    }

    /**
     * Scope to get featured communities.
     */
    public function scopeFeatured(Builder $query): Builder
    {
        return $query->where('is_featured', true);
    }

    /**
     * Scope to get communities by slug.
     */
    public function scopeBySlug(Builder $query, string $slug): Builder
    {
        return $query->where('slug', $slug);
    }

    /**
     * Scope to get communities by category.
     */
    public function scopeByCategory(Builder $query, string $category): Builder
    {
        return $query->where('category', $category);
    }

    /**
     * Scope to get communities with specific tags.
     */
    public function scopeWithTags(Builder $query, array $tags): Builder
    {
        return $query->where(function ($q) use ($tags) {
            foreach ($tags as $tag) {
                $q->orWhereJsonContains('tags', $tag);
            }
        });
    }

    /**
     * Scope to search communities by name or description.
     */
    public function scopeSearch(Builder $query, string $search): Builder
    {
        return $query->where(function ($q) use ($search) {
            $q->where('name', 'like', "%{$search}%")
              ->orWhere('description', 'like', "%{$search}%");
        });
    }

    /**
     * Scope to order by popularity.
     */
    public function scopePopular(Builder $query): Builder
    {
        return $query->orderBy('members_count', 'desc')
                    ->orderBy('content_count', 'desc');
    }

    /**
     * Scope to order by activity.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->orderBy('last_activity_at', 'desc');
    }

    /**
     * Scope to include basic relationships for API responses.
     */
    public function scopeWithBasicRelations(Builder $query): Builder
    {
        return $query->with([
            'creator:id,name,email',
            'creator.profile:id,user_id,display_name,avatar_url',
        ]);
    }

    // Attribute mutators and accessors

    /**
     * Generate unique slug from name.
     */
    protected function slug(): Attribute
    {
        return Attribute::make(
            set: function (string $value): string {
                $slug = Str::slug($value);
                $originalSlug = $slug;
                $counter = 1;

                while (static::where('slug', $slug)->where('id', '!=', $this->id ?? 0)->exists()) {
                    $slug = $originalSlug . '-' . $counter;
                    $counter++;
                }

                return $slug;
            },
        );
    }

    /**
     * Get avatar URL with fallback.
     */
    protected function avatarUrl(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): string => $value ?? '/default-community-avatar.png',
        );
    }

    /**
     * Get cover URL with fallback.
     */
    protected function coverUrl(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): string => $value ?? '/default-community-cover.jpg',
        );
    }

    /**
     * Limit description length.
     */
    protected function description(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value): ?string => $value ? Str::limit($value, 1000) : null,
        );
    }

    // Helper methods

    /**
     * Check if user is a member of the community.
     */
    public function isMember(User $user): bool
    {
        return $this->members()->where('user_id', $user->id)->exists();
    }

    /**
     * Check if user is a moderator of the community.
     */
    public function isModerator(User $user): bool
    {
        return $this->members()
            ->where('user_id', $user->id)
            ->whereIn('community_members.role', ['moderator', 'admin'])
            ->exists();
    }

    /**
     * Check if user is an admin of the community.
     */
    public function isAdmin(User $user): bool
    {
        return $this->members()
            ->where('user_id', $user->id)
            ->where('community_members.role', 'admin')
            ->exists();
    }

    /**
     * Check if user can join the community.
     */
    public function canJoin(User $user): bool
    {
        if (!$this->is_public) {
            return false;
        }

        return !$this->isMember($user) &&
               !$this->memberships()->where('user_id', $user->id)->exists();
    }

    /**
     * Add a member to the community.
     */
    public function addMember(User $user, string $role = 'member'): bool
    {
        if ($this->isMember($user)) {
            return false;
        }

        $isApproved = !$this->requires_approval;

        $this->members()->attach($user->id, [
            'role' => $role,
            'is_approved' => $isApproved,
            'joined_at' => now(),
        ]);

        if ($isApproved) {
            $this->increment('members_count');
        }

        return true;
    }

    /**
     * Remove a member from the community.
     */
    public function removeMember(User $user): bool
    {
        if (!$this->isMember($user)) {
            return false;
        }

        $this->members()->detach($user->id);
        $this->decrement('members_count');

        return true;
    }

    /**
     * Approve a pending membership.
     */
    public function approveMembership(User $user): bool
    {
        $membership = $this->memberships()
            ->where('user_id', $user->id)
            ->where('is_approved', false)
            ->first();

        if (!$membership) {
            return false;
        }

        $membership->update(['is_approved' => true]);
        $this->increment('members_count');

        return true;
    }

    /**
     * Update member role.
     */
    public function updateMemberRole(User $user, string $role): bool
    {
        if (!$this->isMember($user) || !in_array($role, self::MEMBER_ROLES)) {
            return false;
        }

        $this->members()->updateExistingPivot($user->id, ['role' => $role]);

        return true;
    }

    /**
     * Add a tag to the community.
     */
    public function addTag(string $tag): void
    {
        $tags = $this->tags ?? [];
        $tag = trim(strtolower($tag));

        if (!in_array($tag, $tags)) {
            $tags[] = $tag;
            $this->update(['tags' => $tags]);
        }
    }

    /**
     * Remove a tag from the community.
     */
    public function removeTag(string $tag): void
    {
        $tags = $this->tags ?? [];
        $tag = trim(strtolower($tag));

        $tags = array_filter($tags, fn ($t) => $t !== $tag);
        $this->update(['tags' => array_values($tags)]);
    }

    /**
     * Update activity timestamp.
     */
    public function updateActivity(): void
    {
        $this->updateQuietly(['last_activity_at' => now()]);
    }

    /**
     * Get community statistics with caching.
     */
    public function getStats(): array
    {
        return Cache::remember(
            "community.stats.{$this->id}",
            self::CACHE_TTL,
            fn () => [
                'members_count' => $this->members()->count(),
                'content_count' => $this->publishedContent()->count(),
                'recent_content_count' => $this->recentContent()->count(),
                'pending_memberships_count' => $this->pendingMemberships()->count(),
                'moderators_count' => $this->moderators()->count(),
            ]
        );
    }

    /**
     * Get community by slug with caching.
     */
    public static function findBySlug(string $slug): ?self
    {
        return Cache::remember(
            "community.slug.{$slug}",
            self::CACHE_TTL,
            fn () => static::where('slug', $slug)->first()
        );
    }

    /**
     * Clear community cache.
     */
    public function clearCache(): void
    {
        Cache::forget("community.{$this->id}");
        Cache::forget("community.slug.{$this->slug}");
        Cache::forget("community.stats.{$this->id}");
    }
}