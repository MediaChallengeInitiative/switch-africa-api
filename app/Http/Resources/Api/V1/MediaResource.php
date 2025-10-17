<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Media Resource - Optimized for High Performance
 *
 * Handles media file data with CDN optimization and responsive URLs
 */
class MediaResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'filename' => $this->filename,
            'original_name' => $this->original_name,
            'file_path' => $this->file_path,
            'file_url' => $this->file_url,
            'type' => $this->type,
            'mime_type' => $this->mime_type,
            'file_size' => $this->file_size,
            'alt_text' => $this->alt_text,
            'caption' => $this->caption,
            'description' => $this->description,

            // Dimensions for images/videos
            'width' => $this->when(
                in_array($this->type, ['image', 'video']),
                $this->width
            ),
            'height' => $this->when(
                in_array($this->type, ['image', 'video']),
                $this->height
            ),
            'aspect_ratio' => $this->when(
                in_array($this->type, ['image', 'video']) && $this->width && $this->height,
                fn() => round($this->width / $this->height, 2)
            ),

            // Duration for audio/video
            'duration' => $this->when(
                in_array($this->type, ['audio', 'video']),
                $this->duration
            ),
            'duration_formatted' => $this->when(
                in_array($this->type, ['audio', 'video']) && $this->duration,
                fn() => $this->formatDuration($this->duration)
            ),

            // Responsive image URLs for different screen sizes
            'responsive_urls' => $this->when(
                $this->type === 'image',
                fn() => $this->getResponsiveUrls()
            ),

            // Thumbnail URLs
            'thumbnails' => $this->when(
                in_array($this->type, ['image', 'video']),
                fn() => $this->getThumbnailUrls()
            ),

            // CDN and optimization
            'cdn_url' => $this->getCdnUrl(),
            'optimized_url' => $this->getOptimizedUrl(),

            // Download information
            'download_url' => $this->when(
                $this->is_downloadable,
                fn() => route('api.v1.media.download', $this->id)
            ),
            'is_downloadable' => $this->is_downloadable ?? true,

            // Processing status for videos/large files
            'processing_status' => $this->when(
                in_array($this->type, ['video', 'audio']),
                $this->processing_status ?? 'completed'
            ),
            'processing_progress' => $this->when(
                $this->processing_status === 'processing',
                $this->processing_progress ?? 0
            ),

            // Metadata
            'metadata' => $this->when($this->metadata, $this->metadata),
            'exif_data' => $this->when(
                $this->type === 'image' && $this->metadata && isset($this->metadata['exif']),
                $this->metadata['exif']
            ),

            // File information
            'file_extension' => pathinfo($this->filename, PATHINFO_EXTENSION),
            'file_size_formatted' => $this->formatFileSize($this->file_size),
            'is_optimized' => $this->is_optimized ?? false,

            // Security and access
            'is_public' => $this->is_public ?? true,
            'access_level' => $this->access_level ?? 'public',

            // Timestamps
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,

            // Meta information
            'meta' => [
                'is_image' => $this->type === 'image',
                'is_video' => $this->type === 'video',
                'is_audio' => $this->type === 'audio',
                'is_document' => $this->type === 'document',
                'supports_thumbnails' => in_array($this->type, ['image', 'video', 'document']),
                'supports_preview' => in_array($this->type, ['image', 'video', 'audio', 'document']),
                'color_palette' => $this->when(
                    $this->type === 'image' && $this->metadata && isset($this->metadata['colors']),
                    $this->metadata['colors']
                ),
                'accessibility' => [
                    'has_alt_text' => !empty($this->alt_text),
                    'has_caption' => !empty($this->caption),
                    'color_contrast' => $this->metadata['accessibility']['color_contrast'] ?? null,
                ],
            ],
        ];
    }

    /**
     * Format duration from seconds to human readable format.
     */
    private function formatDuration(int $seconds): string
    {
        $hours = floor($seconds / 3600);
        $minutes = floor(($seconds % 3600) / 60);
        $seconds = $seconds % 60;

        if ($hours > 0) {
            return sprintf('%d:%02d:%02d', $hours, $minutes, $seconds);
        }

        return sprintf('%d:%02d', $minutes, $seconds);
    }

    /**
     * Get responsive image URLs for different screen sizes.
     */
    private function getResponsiveUrls(): array
    {
        if ($this->type !== 'image') {
            return [];
        }

        $baseUrl = $this->getCdnUrl();
        $breakpoints = [320, 640, 768, 1024, 1280, 1536, 1920];
        $urls = [];

        foreach ($breakpoints as $width) {
            if ($width <= ($this->width ?? 1920)) {
                $urls["{$width}w"] = $this->generateResponsiveUrl($baseUrl, $width);
            }
        }

        return $urls;
    }

    /**
     * Get thumbnail URLs for different sizes.
     */
    private function getThumbnailUrls(): array
    {
        $baseUrl = $this->getCdnUrl();
        $sizes = ['xs' => 64, 'sm' => 128, 'md' => 256, 'lg' => 512, 'xl' => 1024];
        $thumbnails = [];

        foreach ($sizes as $size => $dimension) {
            $thumbnails[$size] = $this->generateThumbnailUrl($baseUrl, $dimension);
        }

        return $thumbnails;
    }

    /**
     * Get CDN URL with optimization parameters.
     */
    private function getCdnUrl(): string
    {
        $cdnDomain = config('media.cdn_domain');

        if ($cdnDomain) {
            return $cdnDomain . '/' . ltrim($this->file_path, '/');
        }

        return $this->file_url;
    }

    /**
     * Get optimized URL based on user agent and connection.
     */
    private function getOptimizedUrl(): string
    {
        $baseUrl = $this->getCdnUrl();

        if ($this->type !== 'image') {
            return $baseUrl;
        }

        // Add optimization parameters based on image type and user preferences
        $params = [];

        // Auto-format (WebP for supported browsers)
        $params[] = 'f_auto';

        // Quality optimization
        $params[] = 'q_auto:good';

        // Auto-resize for optimal delivery
        if ($this->width > 1920) {
            $params[] = 'w_1920';
        }

        return $baseUrl . (str_contains($baseUrl, '?') ? '&' : '?') . implode(',', $params);
    }

    /**
     * Generate responsive image URL for specific width.
     */
    private function generateResponsiveUrl(string $baseUrl, int $width): string
    {
        return $baseUrl . (str_contains($baseUrl, '?') ? '&' : '?') . "w_{$width},f_auto,q_auto";
    }

    /**
     * Generate thumbnail URL for specific dimension.
     */
    private function generateThumbnailUrl(string $baseUrl, int $dimension): string
    {
        return $baseUrl . (str_contains($baseUrl, '?') ? '&' : '?') . "w_{$dimension},h_{$dimension},c_fill,f_auto,q_auto";
    }

    /**
     * Format file size in human readable format.
     */
    private function formatFileSize(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $factor = floor((strlen((string) $bytes) - 1) / 3);

        return sprintf("%.1f %s", $bytes / (1024 ** $factor), $units[$factor]);
    }

    /**
     * Get additional data that should be wrapped under "meta".
     */
    public function with(Request $request): array
    {
        return [
            'links' => [
                'self' => route('api.v1.media.show', $this->id),
                'download' => $this->when(
                    $this->is_downloadable,
                    fn() => route('api.v1.media.download', $this->id)
                ),
                'thumbnail' => $this->when(
                    in_array($this->type, ['image', 'video']),
                    fn() => $this->generateThumbnailUrl($this->getCdnUrl(), 256)
                ),
            ],
        ];
    }
}
