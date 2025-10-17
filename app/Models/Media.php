<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * Media Model - File Management for Content
 *
 * @property int $id
 * @property string $title
 * @property string|null $description
 * @property string $filename
 * @property string $url
 * @property string $disk
 * @property string $mime_type
 * @property string $type
 * @property int $size
 * @property array|null $metadata
 * @property int $order
 * @property int $user_id
 * @property int|null $content_id
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 */
class Media extends Model
{
    use HasFactory;

    /**
     * Cache TTL for media data (10 minutes)
     */
    public const CACHE_TTL = 600;

    /**
     * Available media types
     */
    public const TYPES = ['image', 'video', 'audio', 'document', 'other'];

    /**
     * Image MIME types
     */
    public const IMAGE_TYPES = [
        'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/svg+xml'
    ];

    /**
     * Video MIME types
     */
    public const VIDEO_TYPES = [
        'video/mp4', 'video/webm', 'video/ogg', 'video/avi', 'video/mov'
    ];

    /**
     * Audio MIME types
     */
    public const AUDIO_TYPES = [
        'audio/mp3', 'audio/wav', 'audio/ogg', 'audio/aac', 'audio/m4a'
    ];

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'title',
        'description',
        'filename',
        'url',
        'disk',
        'mime_type',
        'type',
        'size',
        'metadata',
        'order',
        'user_id',
        'content_id',
    ];

    /**
     * The attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'size' => 'integer',
            'metadata' => 'array',
            'order' => 'integer',
            'user_id' => 'integer',
            'content_id' => 'integer',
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

        static::creating(function (Media $media): void {
            $media->type = $media->type ?? $media->getTypeFromMime();
            $media->order = $media->order ?? 0;
        });

        static::deleting(function (Media $media): void {
            // Delete the actual file when model is deleted
            if ($media->disk && $media->filename) {
                Storage::disk($media->disk)->delete($media->filename);
            }
        });
    }

    /**
     * Get the user who uploaded the media.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the content this media belongs to.
     */
    public function content(): BelongsTo
    {
        return $this->belongsTo(Content::class);
    }

    // Scopes for optimized queries

    /**
     * Scope to get media by type.
     */
    public function scopeByType(Builder $query, string $type): Builder
    {
        return $query->where('type', $type);
    }

    /**
     * Scope to get images only.
     */
    public function scopeImages(Builder $query): Builder
    {
        return $query->where('type', 'image');
    }

    /**
     * Scope to get videos only.
     */
    public function scopeVideos(Builder $query): Builder
    {
        return $query->where('type', 'video');
    }

    /**
     * Scope to get audio files only.
     */
    public function scopeAudio(Builder $query): Builder
    {
        return $query->where('type', 'audio');
    }

    /**
     * Scope to get documents only.
     */
    public function scopeDocuments(Builder $query): Builder
    {
        return $query->where('type', 'document');
    }

    /**
     * Scope to order by upload order.
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('order', 'asc')->orderBy('created_at', 'asc');
    }

    /**
     * Scope to get media for specific content.
     */
    public function scopeForContent(Builder $query, int $contentId): Builder
    {
        return $query->where('content_id', $contentId);
    }

    /**
     * Scope to get media by user.
     */
    public function scopeByUser(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    // Attribute mutators and accessors

    /**
     * Get formatted file size.
     */
    protected function formattedSize(): Attribute
    {
        return Attribute::make(
            get: function (): string {
                $bytes = $this->size;
                $units = ['B', 'KB', 'MB', 'GB', 'TB'];

                for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
                    $bytes /= 1024;
                }

                return round($bytes, 2) . ' ' . $units[$i];
            },
        );
    }

    /**
     * Get full URL with CDN support.
     */
    protected function url(): Attribute
    {
        return Attribute::make(
            get: function (?string $value): string {
                if ($value && (str_starts_with($value, 'http://') || str_starts_with($value, 'https://'))) {
                    return $value;
                }

                if ($this->disk && $this->filename) {
                    return Storage::disk($this->disk)->url($this->filename);
                }

                return $value ?? '';
            },
        );
    }

    /**
     * Check if file exists on disk.
     */
    protected function exists(): Attribute
    {
        return Attribute::make(
            get: function (): bool {
                if (!$this->disk || !$this->filename) {
                    return false;
                }

                return Storage::disk($this->disk)->exists($this->filename);
            },
        );
    }

    // Helper methods

    /**
     * Determine media type from MIME type.
     */
    public function getTypeFromMime(): string
    {
        if (in_array($this->mime_type, self::IMAGE_TYPES)) {
            return 'image';
        }

        if (in_array($this->mime_type, self::VIDEO_TYPES)) {
            return 'video';
        }

        if (in_array($this->mime_type, self::AUDIO_TYPES)) {
            return 'audio';
        }

        if (str_starts_with($this->mime_type, 'application/') || str_starts_with($this->mime_type, 'text/')) {
            return 'document';
        }

        return 'other';
    }

    /**
     * Check if media is an image.
     */
    public function isImage(): bool
    {
        return $this->type === 'image';
    }

    /**
     * Check if media is a video.
     */
    public function isVideo(): bool
    {
        return $this->type === 'video';
    }

    /**
     * Check if media is audio.
     */
    public function isAudio(): bool
    {
        return $this->type === 'audio';
    }

    /**
     * Check if media is a document.
     */
    public function isDocument(): bool
    {
        return $this->type === 'document';
    }

    /**
     * Get image dimensions from metadata.
     */
    public function getDimensions(): ?array
    {
        if (!$this->isImage() || !$this->metadata) {
            return null;
        }

        return [
            'width' => $this->metadata['width'] ?? null,
            'height' => $this->metadata['height'] ?? null,
        ];
    }

    /**
     * Get video duration from metadata.
     */
    public function getDuration(): ?int
    {
        if (!$this->isVideo() || !$this->metadata) {
            return null;
        }

        return $this->metadata['duration'] ?? null;
    }

    /**
     * Generate thumbnail URL for images and videos.
     */
    public function getThumbnailUrl(int $width = 300, int $height = 200): ?string
    {
        if (!$this->isImage() && !$this->isVideo()) {
            return null;
        }

        // This would integrate with image processing service (like Cloudinary, ImageKit, etc.)
        // For now, return the original URL
        return $this->url;
    }

    /**
     * Move to different order position.
     */
    public function moveToOrder(int $newOrder): bool
    {
        if ($this->content_id) {
            // Reorder other media in the same content
            static::where('content_id', $this->content_id)
                ->where('order', '>=', $newOrder)
                ->where('id', '!=', $this->id)
                ->increment('order');
        }

        return $this->update(['order' => $newOrder]);
    }

    /**
     * Duplicate media file.
     */
    public function duplicate(): ?self
    {
        if (!$this->exists) {
            return null;
        }

        $newFilename = 'copy_' . time() . '_' . $this->filename;

        if (!Storage::disk($this->disk)->copy($this->filename, $newFilename)) {
            return null;
        }

        return static::create([
            'title' => 'Copy of ' . $this->title,
            'description' => $this->description,
            'filename' => $newFilename,
            'disk' => $this->disk,
            'mime_type' => $this->mime_type,
            'type' => $this->type,
            'size' => $this->size,
            'metadata' => $this->metadata,
            'order' => $this->order + 1,
            'user_id' => $this->user_id,
            'content_id' => $this->content_id,
        ]);
    }

    /**
     * Get media statistics with caching.
     */
    public function getStats(): array
    {
        return Cache::remember(
            "media.stats.{$this->id}",
            self::CACHE_TTL,
            fn () => [
                'size' => $this->size,
                'formatted_size' => $this->formatted_size,
                'type' => $this->type,
                'mime_type' => $this->mime_type,
                'exists' => $this->exists,
                'dimensions' => $this->getDimensions(),
                'duration' => $this->getDuration(),
            ]
        );
    }

    /**
     * Clear media cache.
     */
    public function clearCache(): void
    {
        Cache::forget("media.stats.{$this->id}");
    }
}