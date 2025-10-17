<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * Payment Model - Mobile Money and Payment Processing
 *
 * @property int $id
 * @property string $transaction_id
 * @property string $external_transaction_id
 * @property string $type
 * @property string $method
 * @property string $provider
 * @property string $status
 * @property float $amount
 * @property string $currency
 * @property float|null $fee
 * @property string|null $description
 * @property array|null $metadata
 * @property int $user_id
 * @property string|null $phone_number
 * @property string|null $reference
 * @property string|null $failure_reason
 * @property \Carbon\Carbon|null $processed_at
 * @property \Carbon\Carbon|null $completed_at
 * @property \Carbon\Carbon|null $failed_at
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 */
class Payment extends Model
{
    use HasFactory;

    /**
     * Cache TTL for payment data (5 minutes)
     */
    public const CACHE_TTL = 300;

    /**
     * Available payment types
     */
    public const TYPES = ['subscription', 'donation', 'premium_content', 'advertisement', 'merchandise'];

    /**
     * Available payment methods
     */
    public const METHODS = ['mobile_money', 'card', 'bank_transfer', 'crypto'];

    /**
     * Available mobile money providers
     */
    public const PROVIDERS = [
        'mtn_momo' => 'MTN Mobile Money',
        'airtel_money' => 'Airtel Money',
        'orange_money' => 'Orange Money',
        'vodacom_mpesa' => 'Vodacom M-Pesa',
        'tigo_pesa' => 'Tigo Pesa',
        'ecocash' => 'EcoCash',
        'mpesa' => 'M-Pesa Kenya',
        'stripe' => 'Stripe',
        'paypal' => 'PayPal',
        'flutterwave' => 'Flutterwave',
        'paystack' => 'Paystack',
    ];

    /**
     * Available payment statuses
     */
    public const STATUSES = ['pending', 'processing', 'completed', 'failed', 'cancelled', 'refunded'];

    /**
     * Available currencies (African focus)
     */
    public const CURRENCIES = [
        'USD' => 'US Dollar',
        'UGX' => 'Ugandan Shilling',
        'KES' => 'Kenyan Shilling',
        'TZS' => 'Tanzanian Shilling',
        'RWF' => 'Rwandan Franc',
        'ETB' => 'Ethiopian Birr',
        'GHS' => 'Ghanaian Cedi',
        'NGN' => 'Nigerian Naira',
        'ZAR' => 'South African Rand',
        'MAD' => 'Moroccan Dirham',
        'EGP' => 'Egyptian Pound',
    ];

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'transaction_id',
        'external_transaction_id',
        'type',
        'method',
        'provider',
        'status',
        'amount',
        'currency',
        'fee',
        'description',
        'metadata',
        'user_id',
        'phone_number',
        'reference',
        'failure_reason',
        'processed_at',
        'completed_at',
        'failed_at',
    ];

    /**
     * The attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'amount' => 'float',
            'fee' => 'float',
            'metadata' => 'array',
            'user_id' => 'integer',
            'processed_at' => 'datetime',
            'completed_at' => 'datetime',
            'failed_at' => 'datetime',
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

        static::creating(function (Payment $payment): void {
            if (empty($payment->transaction_id)) {
                $payment->transaction_id = $payment->generateTransactionId();
            }
            $payment->status = $payment->status ?? 'pending';
            $payment->currency = $payment->currency ?? 'USD';
        });

        static::updated(function (Payment $payment): void {
            Cache::forget("user.stats.{$payment->user_id}");

            // Create notification for user on status change
            if ($payment->wasChanged('status')) {
                $payment->notifyUser();
            }
        });
    }

    /**
     * Get the user who made the payment.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // Scopes for optimized queries

    /**
     * Scope to get payments by status.
     */
    public function scopeByStatus(Builder $query, string $status): Builder
    {
        return $query->where('status', $status);
    }

    /**
     * Scope to get pending payments.
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', 'pending');
    }

    /**
     * Scope to get processing payments.
     */
    public function scopeProcessing(Builder $query): Builder
    {
        return $query->where('status', 'processing');
    }

    /**
     * Scope to get completed payments.
     */
    public function scopeCompleted(Builder $query): Builder
    {
        return $query->where('status', 'completed');
    }

    /**
     * Scope to get failed payments.
     */
    public function scopeFailed(Builder $query): Builder
    {
        return $query->where('status', 'failed');
    }

    /**
     * Scope to get payments by type.
     */
    public function scopeByType(Builder $query, string $type): Builder
    {
        return $query->where('type', $type);
    }

    /**
     * Scope to get payments by method.
     */
    public function scopeByMethod(Builder $query, string $method): Builder
    {
        return $query->where('method', $method);
    }

    /**
     * Scope to get mobile money payments.
     */
    public function scopeMobileMoney(Builder $query): Builder
    {
        return $query->where('method', 'mobile_money');
    }

    /**
     * Scope to get payments by provider.
     */
    public function scopeByProvider(Builder $query, string $provider): Builder
    {
        return $query->where('provider', $provider);
    }

    /**
     * Scope to get payments by user.
     */
    public function scopeByUser(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    /**
     * Scope to get payments within date range.
     */
    public function scopeInDateRange(Builder $query, string $startDate, string $endDate): Builder
    {
        return $query->whereBetween('created_at', [$startDate, $endDate]);
    }

    /**
     * Scope to get recent payments (last 30 days).
     */
    public function scopeRecent(Builder $query): Builder
    {
        return $query->where('created_at', '>=', now()->subDays(30));
    }

    /**
     * Scope to get payments above amount.
     */
    public function scopeAboveAmount(Builder $query, float $amount): Builder
    {
        return $query->where('amount', '>=', $amount);
    }

    /**
     * Scope to include user data.
     */
    public function scopeWithUser(Builder $query): Builder
    {
        return $query->with([
            'user:id,name,email,phone',
        ]);
    }

    // Helper methods

    /**
     * Generate unique transaction ID.
     */
    private function generateTransactionId(): string
    {
        do {
            $id = 'TXN_' . strtoupper(uniqid()) . '_' . time();
        } while (static::where('transaction_id', $id)->exists());

        return $id;
    }

    /**
     * Check if payment is pending.
     */
    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    /**
     * Check if payment is processing.
     */
    public function isProcessing(): bool
    {
        return $this->status === 'processing';
    }

    /**
     * Check if payment is completed.
     */
    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    /**
     * Check if payment is failed.
     */
    public function isFailed(): bool
    {
        return $this->status === 'failed';
    }

    /**
     * Check if payment is cancelled.
     */
    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }

    /**
     * Check if payment is refunded.
     */
    public function isRefunded(): bool
    {
        return $this->status === 'refunded';
    }

    /**
     * Mark payment as processing.
     */
    public function markAsProcessing(): bool
    {
        if (!$this->isPending()) {
            return false;
        }

        return $this->update([
            'status' => 'processing',
            'processed_at' => now(),
        ]);
    }

    /**
     * Mark payment as completed.
     */
    public function markAsCompleted(string $externalTransactionId = null): bool
    {
        if ($this->isCompleted()) {
            return false;
        }

        $data = [
            'status' => 'completed',
            'completed_at' => now(),
        ];

        if ($externalTransactionId) {
            $data['external_transaction_id'] = $externalTransactionId;
        }

        return $this->update($data);
    }

    /**
     * Mark payment as failed.
     */
    public function markAsFailed(string $reason = null): bool
    {
        if ($this->isFailed()) {
            return false;
        }

        return $this->update([
            'status' => 'failed',
            'failure_reason' => $reason,
            'failed_at' => now(),
        ]);
    }

    /**
     * Cancel the payment.
     */
    public function cancel(): bool
    {
        if (!$this->isPending() && !$this->isProcessing()) {
            return false;
        }

        return $this->update(['status' => 'cancelled']);
    }

    /**
     * Process refund.
     */
    public function refund(): bool
    {
        if (!$this->isCompleted()) {
            return false;
        }

        return $this->update(['status' => 'refunded']);
    }

    /**
     * Get formatted amount with currency.
     */
    public function getFormattedAmount(): string
    {
        return number_format($this->amount, 2) . ' ' . $this->currency;
    }

    /**
     * Get net amount (amount - fee).
     */
    public function getNetAmount(): float
    {
        return $this->amount - ($this->fee ?? 0);
    }

    /**
     * Get formatted net amount.
     */
    public function getFormattedNetAmount(): string
    {
        return number_format($this->getNetAmount(), 2) . ' ' . $this->currency;
    }

    /**
     * Get processing time duration.
     */
    public function getProcessingDuration(): ?int
    {
        if (!$this->processed_at || !$this->completed_at) {
            return null;
        }

        return $this->completed_at->diffInSeconds($this->processed_at);
    }

    /**
     * Get provider display name.
     */
    public function getProviderName(): string
    {
        return self::PROVIDERS[$this->provider] ?? $this->provider;
    }

    /**
     * Check if payment is mobile money.
     */
    public function isMobileMoney(): bool
    {
        return $this->method === 'mobile_money';
    }

    /**
     * Notify user about payment status change.
     */
    private function notifyUser(): void
    {
        $status = $this->status;
        $title = match ($status) {
            'completed' => 'Payment Successful',
            'failed' => 'Payment Failed',
            'cancelled' => 'Payment Cancelled',
            'refunded' => 'Payment Refunded',
            default => 'Payment Update',
        };

        $message = match ($status) {
            'completed' => "Your payment of {$this->getFormattedAmount()} has been completed successfully.",
            'failed' => "Your payment of {$this->getFormattedAmount()} has failed. Reason: {$this->failure_reason}",
            'cancelled' => "Your payment of {$this->getFormattedAmount()} has been cancelled.",
            'refunded' => "Your payment of {$this->getFormattedAmount()} has been refunded.",
            default => "Your payment status has been updated to {$status}.",
        };

        $priority = $status === 'failed' ? 'high' : 'medium';

        Notification::createForUser(
            $this->user_id,
            $status === 'completed' ? 'payment_successful' : 'payment_failed',
            $title,
            $message,
            [
                'priority' => $priority,
                'related_model' => 'Payment',
                'related_id' => $this->id,
                'data' => [
                    'payment_id' => $this->id,
                    'transaction_id' => $this->transaction_id,
                    'amount' => $this->amount,
                    'currency' => $this->currency,
                ],
            ]
        );
    }

    /**
     * Get payment statistics for a user.
     */
    public static function getStatsForUser(int $userId): array
    {
        return Cache::remember(
            "user.payments.stats.{$userId}",
            self::CACHE_TTL,
            fn () => [
                'total_count' => static::where('user_id', $userId)->count(),
                'completed_count' => static::where('user_id', $userId)->completed()->count(),
                'total_amount' => static::where('user_id', $userId)->completed()->sum('amount'),
                'failed_count' => static::where('user_id', $userId)->failed()->count(),
                'pending_count' => static::where('user_id', $userId)->pending()->count(),
            ]
        );
    }

    /**
     * Get payment statistics by provider.
     */
    public static function getProviderStats(): array
    {
        return Cache::remember(
            'payments.provider.stats',
            self::CACHE_TTL,
            function () {
                $stats = [];
                foreach (self::PROVIDERS as $provider => $name) {
                    $stats[$provider] = [
                        'name' => $name,
                        'total_count' => static::where('provider', $provider)->count(),
                        'completed_count' => static::where('provider', $provider)->completed()->count(),
                        'total_amount' => static::where('provider', $provider)->completed()->sum('amount'),
                        'success_rate' => 0,
                    ];

                    if ($stats[$provider]['total_count'] > 0) {
                        $stats[$provider]['success_rate'] = round(
                            ($stats[$provider]['completed_count'] / $stats[$provider]['total_count']) * 100,
                            2
                        );
                    }
                }
                return $stats;
            }
        );
    }
}