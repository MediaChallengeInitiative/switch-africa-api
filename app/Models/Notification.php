<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * Notification Model - User Notifications System
 *
 * @property int $id
 * @property string $type
 * @property string $title
 * @property string $message
 * @property array|null $data
 * @property string|null $action_url
 * @property string $priority
 * @property int $user_id
 * @property int|null $related_user_id
 * @property string|null $related_model
 * @property int|null $related_id
 * @property \Carbon\Carbon|null $read_at
 * @property \Carbon\Carbon|null $email_sent_at
 * @property \Carbon\Carbon|null $push_sent_at
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 */
class Notification extends Model
{
    use HasFactory;

    /**
     * Cache TTL for notification data (2 minutes)
     */
    public const CACHE_TTL = 120;

    /**
     * Available notification types
     */
    public const TYPES = [
        'content_published',
        'content_liked',
        'content_commented',
        'community_joined',
        'community_approved',
        'community_role_changed',
        'user_followed',
        'payment_successful',
        'payment_failed',
        'system_announcement',
        'security_alert',
    ];

    /**
     * Available priority levels
     */
    public const PRIORITIES = ['low', 'medium', 'high', 'urgent'];

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'type',
        'title',
        'message',
        'data',
        'action_url',
        'priority',
        'user_id',
        'related_user_id',
        'related_model',
        'related_id',
        'read_at',
        'email_sent_at',
        'push_sent_at',
    ];

    /**
     * The attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'data' => 'array',
            'user_id' => 'integer',
            'related_user_id' => 'integer',
            'related_id' => 'integer',
            'read_at' => 'datetime',
            'email_sent_at' => 'datetime',
            'push_sent_at' => 'datetime',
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

        static::creating(function (Notification $notification): void {
            $notification->priority = $notification->priority ?? 'medium';
        });

        static::updated(function (Notification $notification): void {
            if ($notification->wasChanged('read_at')) {
                Cache::forget("user.stats.{$notification->user_id}");
            }
        });
    }

    /**
     * Get the user who receives the notification.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the user who triggered the notification (if applicable).
     */
    public function relatedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'related_user_id');
    }

    /**
     * Get the related model (polymorphic-like behavior).
     */
    public function getRelatedModel(): ?Model
    {
        if (!$this->related_model || !$this->related_id) {
            return null;
        }

        $modelClass = "App\\Models\\{$this->related_model}";

        if (!class_exists($modelClass)) {
            return null;
        }

        return $modelClass::find($this->related_id);
    }

    // Scopes for optimized queries

    /**
     * Scope to get unread notifications.
     */
    public function scopeUnread(Builder $query): Builder
    {
        return $query->whereNull('read_at');
    }

    /**
     * Scope to get read notifications.
     */
    public function scopeRead(Builder $query): Builder
    {
        return $query->whereNotNull('read_at');
    }

    /**
     * Scope to get notifications by type.
     */
    public function scopeByType(Builder $query, string $type): Builder
    {
        return $query->where('type', $type);
    }

    /**
     * Scope to get notifications by priority.
     */
    public function scopeByPriority(Builder $query, string $priority): Builder
    {
        return $query->where('priority', $priority);
    }

    /**
     * Scope to get high and urgent priority notifications.
     */
    public function scopeHighPriority(Builder $query): Builder
    {
        return $query->whereIn('priority', ['high', 'urgent']);
    }

    /**
     * Scope to get notifications for a specific user.
     */
    public function scopeForUser(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    /**
     * Scope to get recent notifications (last 30 days).
     */
    public function scopeRecent(Builder $query): Builder
    {
        return $query->where('created_at', '>=', now()->subDays(30));
    }

    /**
     * Scope to get notifications that need email sending.
     */
    public function scopePendingEmail(Builder $query): Builder
    {
        return $query->whereNull('email_sent_at')
                    ->whereIn('priority', ['high', 'urgent']);
    }

    /**
     * Scope to get notifications that need push sending.
     */
    public function scopePendingPush(Builder $query): Builder
    {
        return $query->whereNull('push_sent_at')
                    ->whereIn('priority', ['medium', 'high', 'urgent']);
    }

    /**
     * Scope to include user data.
     */
    public function scopeWithUser(Builder $query): Builder
    {
        return $query->with([
            'user:id,name,email',
            'relatedUser:id,name,email',
        ]);
    }

    // Helper methods

    /**
     * Check if notification is unread.
     */
    public function isUnread(): bool
    {
        return $this->read_at === null;
    }

    /**
     * Check if notification is read.
     */
    public function isRead(): bool
    {
        return $this->read_at !== null;
    }

    /**
     * Mark notification as read.
     */
    public function markAsRead(): bool
    {
        if ($this->isRead()) {
            return false;
        }

        return $this->update(['read_at' => now()]);
    }

    /**
     * Mark notification as unread.
     */
    public function markAsUnread(): bool
    {
        if ($this->isUnread()) {
            return false;
        }

        return $this->update(['read_at' => null]);
    }

    /**
     * Check if email was sent.
     */
    public function emailSent(): bool
    {
        return $this->email_sent_at !== null;
    }

    /**
     * Check if push notification was sent.
     */
    public function pushSent(): bool
    {
        return $this->push_sent_at !== null;
    }

    /**
     * Mark email as sent.
     */
    public function markEmailSent(): bool
    {
        return $this->update(['email_sent_at' => now()]);
    }

    /**
     * Mark push notification as sent.
     */
    public function markPushSent(): bool
    {
        return $this->update(['push_sent_at' => now()]);
    }

    /**
     * Check if notification is high priority.
     */
    public function isHighPriority(): bool
    {
        return in_array($this->priority, ['high', 'urgent']);
    }

    /**
     * Check if notification is urgent.
     */
    public function isUrgent(): bool
    {
        return $this->priority === 'urgent';
    }

    /**
     * Get notification age in human readable format.
     */
    public function getAge(): string
    {
        return $this->created_at->diffForHumans();
    }

    /**
     * Get notification icon based on type.
     */
    public function getIcon(): string
    {
        return match ($this->type) {
            'content_published' => 'article',
            'content_liked' => 'heart',
            'content_commented' => 'comment',
            'community_joined' => 'users',
            'community_approved' => 'check-circle',
            'community_role_changed' => 'shield',
            'user_followed' => 'user-plus',
            'payment_successful' => 'credit-card',
            'payment_failed' => 'alert-circle',
            'system_announcement' => 'megaphone',
            'security_alert' => 'shield-alert',
            default => 'bell',
        };
    }

    /**
     * Get notification color based on priority.
     */
    public function getColor(): string
    {
        return match ($this->priority) {
            'low' => 'gray',
            'medium' => 'blue',
            'high' => 'orange',
            'urgent' => 'red',
            default => 'blue',
        };
    }

    /**
     * Create a new notification for a user.
     */
    public static function createForUser(
        int $userId,
        string $type,
        string $title,
        string $message,
        array $options = []
    ): self {
        return static::create([
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'data' => $options['data'] ?? null,
            'action_url' => $options['action_url'] ?? null,
            'priority' => $options['priority'] ?? 'medium',
            'user_id' => $userId,
            'related_user_id' => $options['related_user_id'] ?? null,
            'related_model' => $options['related_model'] ?? null,
            'related_id' => $options['related_id'] ?? null,
        ]);
    }

    /**
     * Create bulk notifications for multiple users.
     */
    public static function createBulk(
        array $userIds,
        string $type,
        string $title,
        string $message,
        array $options = []
    ): int {
        $notifications = [];
        $now = now();

        foreach ($userIds as $userId) {
            $notifications[] = [
                'type' => $type,
                'title' => $title,
                'message' => $message,
                'data' => isset($options['data']) ? json_encode($options['data']) : null,
                'action_url' => $options['action_url'] ?? null,
                'priority' => $options['priority'] ?? 'medium',
                'user_id' => $userId,
                'related_user_id' => $options['related_user_id'] ?? null,
                'related_model' => $options['related_model'] ?? null,
                'related_id' => $options['related_id'] ?? null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        return static::insert($notifications);
    }

    /**
     * Mark all notifications as read for a user.
     */
    public static function markAllAsReadForUser(int $userId): int
    {
        return static::where('user_id', $userId)
                    ->whereNull('read_at')
                    ->update(['read_at' => now()]);
    }

    /**
     * Delete old read notifications (older than 90 days).
     */
    public static function cleanupOldNotifications(): int
    {
        return static::where('read_at', '<', now()->subDays(90))->delete();
    }

    /**
     * Get notification statistics for a user.
     */
    public static function getStatsForUser(int $userId): array
    {
        return Cache::remember(
            "user.notifications.stats.{$userId}",
            self::CACHE_TTL,
            fn () => [
                'total_count' => static::where('user_id', $userId)->count(),
                'unread_count' => static::where('user_id', $userId)->unread()->count(),
                'high_priority_unread' => static::where('user_id', $userId)->unread()->highPriority()->count(),
                'recent_count' => static::where('user_id', $userId)->recent()->count(),
            ]
        );
    }
}