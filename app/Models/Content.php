<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Content Model - News and Media Content
 *
 * @property int $id
 * @property string $title
 * @property string $slug
 * @property string|null $body
 * @property string|null $excerpt
 * @property string $type
 * @property string $status
 * @property bool $is_featured
 * @property bool $is_premium
 * @property int $view_count
 * @property int $like_count
 * @property int $share_count
 * @property int $comment_count
 * @property int $user_id
 * @property int|null $community_id
 * @property array|null $tags
 * @property array|null $metadata
 * @property string|null $featured_image_url
 * @property string|null $source_url
 * @property \Carbon\Carbon|null $published_at
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 * @property \Carbon\Carbon|null $deleted_at
 */
class Content extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * Cache TTL for content data (5 minutes)
     */
    public const CACHE_TTL = 300;

    /**
     * Available content types
     */
    public const TYPES = ['article', 'news', 'opinion', 'interview', 'video', 'podcast', 'photo'];

    /**
     * Available content statuses
     */
    public const STATUSES = ['draft', 'pending', 'published', 'archived', 'rejected'];

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'title',
        'slug',
        'body',
        'excerpt',
        'type',
        'status',
        'is_featured',
        'is_premium',
        'view_count',
        'like_count',
        'share_count',
        'comment_count',
        'user_id',
        'community_id',
        'tags',
        'metadata',
        'featured_image_url',
        'source_url',
        'published_at',
    ];

    /**
     * The attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'is_featured' => 'boolean',
            'is_premium' => 'boolean',
            'published_at' => 'datetime',
            'view_count' => 'integer',
            'like_count' => 'integer',
            'share_count' => 'integer',
            'comment_count' => 'integer',
            'user_id' => 'integer',
            'community_id' => 'integer',
            'tags' => 'array',
            'metadata' => 'array',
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

        static::creating(function (Content $content): void {
            if (empty($content->slug)) {
                $content->slug = Str::slug($content->title);
            }
            $content->view_count = $content->view_count ?? 0;
            $content->like_count = $content->like_count ?? 0;
            $content->share_count = $content->share_count ?? 0;
            $content->comment_count = $content->comment_count ?? 0;

            if (empty($content->excerpt) && !empty($content->body)) {
                $content->excerpt = Str::limit(strip_tags($content->body), 200);
            }
        });

        static::updating(function (Content $content): void {
            if ($content->isDirty('title') && empty($content->slug)) {
                $content->slug = Str::slug($content->title);
            }

            if ($content->isDirty('body') && empty($content->excerpt)) {
                $content->excerpt = Str::limit(strip_tags($content->body), 200);
            }
        });

        static::updated(function (Content $content): void {
            Cache::forget("content.{$content->id}");
            Cache::forget("content.slug.{$content->slug}");

            if ($content->community_id) {
                Cache::forget("community.stats.{$content->community_id}");
            }

            Cache::forget("user.stats.{$content->user_id}");
        });

        static::deleted(function (Content $content): void {
            Cache::forget("content.{$content->id}");
            Cache::forget("content.slug.{$content->slug}");
        });
    }

    /**
     * Get the author of the content.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the author (alias for user).
     */
    public function author(): BelongsTo
    {
        return $this->user();
    }

    /**
     * Get the community this content belongs to.
     */
    public function community(): BelongsTo
    {
        return $this->belongsTo(Community::class);
    }

    /**
     * Get the media files associated with this content.
     */
    public function media(): HasMany
    {
        return $this->hasMany(Media::class)
            ->orderBy('order', 'asc');
    }

    /**
     * Get the content comments.
     */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class)
            ->orderBy('created_at', 'desc');
    }

    /**
     * Get approved comments only.
     */
    public function approvedComments(): HasMany
    {
        return $this->hasMany(Comment::class)
            ->where('status', 'approved')
            ->orderBy('created_at', 'desc');
    }

    // Scopes for optimized queries

    /**
     * Scope to get published content only.
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    /**
     * Scope to get draft content.
     */
    public function scopeDraft(Builder $query): Builder
    {
        return $query->where('status', 'draft');
    }

    /**
     * Scope to get pending content.
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', 'pending');
    }

    /**
     * Scope to get content by type.
     */
    public function scopeByType(Builder $query, string $type): Builder
    {
        return $query->where('type', $type);
    }

    /**
     * Scope to get featured content.
     */
    public function scopeFeatured(Builder $query): Builder
    {
        return $query->where('is_featured', true);
    }

    /**
     * Scope to get premium content.
     */
    public function scopePremium(Builder $query): Builder
    {
        return $query->where('is_premium', true);
    }

    /**
     * Scope to get content for a specific community.
     */
    public function scopeForCommunity(Builder $query, int $communityId): Builder
    {
        return $query->where('community_id', $communityId);
    }

    /**
     * Scope to get content by author.
     */
    public function scopeByAuthor(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    /**
     * Scope to get content with specific tags.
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
     * Scope to search content by title, excerpt, or body.
     */
    public function scopeSearch(Builder $query, string $search): Builder
    {
        return $query->where(function ($q) use ($search) {
            $q->where('title', 'like', "%{$search}%")
              ->orWhere('excerpt', 'like', "%{$search}%")
              ->orWhere('body', 'like', "%{$search}%");
        });
    }

    /**
     * Scope to order by popularity.
     */
    public function scopePopular(Builder $query): Builder
    {
        return $query->orderByDesc('view_count')
                    ->orderByDesc('like_count')
                    ->orderByDesc('share_count');
    }

    /**
     * Scope to order by recent activity.
     */
    public function scopeRecent(Builder $query): Builder
    {
        return $query->orderByDesc('published_at')
                    ->orderByDesc('created_at');
    }

    /**
     * Scope to get trending content (popular in last 7 days).
     */
    public function scopeTrending(Builder $query): Builder
    {
        return $query->where('published_at', '>=', now()->subDays(7))
                    ->orderByDesc('view_count')
                    ->orderByDesc('like_count');
    }

    /**
     * Scope to include basic relationships for API responses.
     */
    public function scopeWithBasicRelations(Builder $query): Builder
    {
        return $query->with([
            'user:id,name,email',
            'user.profile:id,user_id,display_name,avatar_url',
            'community:id,name,slug,avatar_url',
            'media:id,content_id,url,type,title',
        ]);
    }

    // Attribute mutators and accessors

    /**
     * Generate unique slug from title.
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
     * Get reading time estimate in minutes.
     */
    protected function readingTime(): Attribute
    {
        return Attribute::make(
            get: function (): int {
                $wordCount = str_word_count(strip_tags($this->body ?? ''));
                return max(1, (int) ceil($wordCount / 200)); // Average reading speed: 200 words/minute
            },
        );
    }

    /**
     * Get featured image URL with fallback.
     */
    protected function featuredImageUrl(): Attribute
    {
        return Attribute::make(
            get: function (?string $value): ?string {
                if ($value) {
                    return $value;
                }

                // Try to get first image from media
                $firstImage = $this->media()->where('type', 'image')->first();
                return $firstImage?->url;
            },
        );
    }

    /**
     * Get excerpt with fallback to body.
     */
    protected function excerpt(): Attribute
    {
        return Attribute::make(
            get: function (?string $value): string {
                if ($value) {
                    return $value;
                }

                return Str::limit(strip_tags($this->body ?? ''), 200);
            },
        );
    }

    // Helper methods

    /**
     * Check if content is published.
     */
    public function isPublished(): bool
    {
        return $this->status === 'published' &&
               $this->published_at !== null &&
               $this->published_at <= now();
    }

    /**
     * Check if content is draft.
     */
    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    /**
     * Check if content is pending approval.
     */
    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    /**
     * Check if user can edit this content.
     */
    public function canEdit(User $user): bool
    {
        if ($user->id === $this->user_id) {
            return true;
        }

        if ($this->community_id && $this->community->isModerator($user)) {
            return true;
        }

        return $user->isAdmin();
    }

    /**
     * Publish the content.
     */
    public function publish(): bool
    {
        if ($this->isPublished()) {
            return false;
        }

        return $this->update([
            'status' => 'published',
            'published_at' => now(),
        ]);
    }

    /**
     * Unpublish the content.
     */
    public function unpublish(): bool
    {
        if (!$this->isPublished()) {
            return false;
        }

        return $this->update([
            'status' => 'draft',
            'published_at' => null,
        ]);
    }

    /**
     * Increment view count.
     */
    public function incrementViews(): void
    {
        $this->increment('view_count');
        Cache::forget("content.{$this->id}");
    }

    /**
     * Increment like count.
     */
    public function incrementLikes(): void
    {
        $this->increment('like_count');
        Cache::forget("content.{$this->id}");
    }

    /**
     * Increment share count.
     */
    public function incrementShares(): void
    {
        $this->increment('share_count');
        Cache::forget("content.{$this->id}");
    }

    /**
     * Add a tag to the content.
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
     * Remove a tag from the content.
     */
    public function removeTag(string $tag): void
    {
        $tags = $this->tags ?? [];
        $tag = trim(strtolower($tag));

        $tags = array_filter($tags, fn ($t) => $t !== $tag);
        $this->update(['tags' => array_values($tags)]);
    }

    /**
     * Get content statistics with caching.
     */
    public function getStats(): array
    {
        return Cache::remember(
            "content.stats.{$this->id}",
            self::CACHE_TTL,
            fn () => [
                'view_count' => $this->view_count,
                'like_count' => $this->like_count,
                'share_count' => $this->share_count,
                'comment_count' => $this->approvedComments()->count(),
                'media_count' => $this->media()->count(),
                'reading_time' => $this->reading_time,
            ]
        );
    }

    /**
     * Get content by slug with caching.
     */
    public static function findBySlug(string $slug): ?self
    {
        return Cache::remember(
            "content.slug.{$slug}",
            self::CACHE_TTL,
            fn () => static::where('slug', $slug)->first()
        );
    }

    /**
     * Clear content cache.
     */
    public function clearCache(): void
    {
        Cache::forget("content.{$this->id}");
        Cache::forget("content.slug.{$this->slug}");
        Cache::forget("content.stats.{$this->id}");
    }
}