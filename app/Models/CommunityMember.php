<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * CommunityMember Model - Pivot Model for Community Memberships
 *
 * @property int $id
 * @property int $community_id
 * @property int $user_id
 * @property string $role
 * @property bool $is_approved
 * @property \Carbon\Carbon|null $joined_at
 * @property \Carbon\Carbon|null $approved_at
 * @property int|null $approved_by
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 */
class CommunityMember extends Model
{
    use HasFactory;

    /**
     * Cache TTL for membership data (5 minutes)
     */
    public const CACHE_TTL = 300;

    /**
     * Available member roles
     */
    public const ROLES = ['member', 'moderator', 'admin'];

    /**
     * The table associated with the model.
     */
    protected $table = 'community_members';

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'community_id',
        'user_id',
        'role',
        'is_approved',
        'joined_at',
        'approved_at',
        'approved_by',
    ];

    /**
     * The attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'community_id' => 'integer',
            'user_id' => 'integer',
            'is_approved' => 'boolean',
            'joined_at' => 'datetime',
            'approved_at' => 'datetime',
            'approved_by' => 'integer',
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

        static::creating(function (CommunityMember $member): void {
            $member->role = $member->role ?? 'member';
            $member->is_approved = $member->is_approved ?? false;
        });

        static::updated(function (CommunityMember $member): void {
            // Clear related caches
            Cache::forget("community.stats.{$member->community_id}");
            Cache::forget("user.stats.{$member->user_id}");

            // If approved status changed, update community member count
            if ($member->wasChanged('is_approved')) {
                $community = $member->community;
                if ($member->is_approved) {
                    $community->increment('members_count');
                    $member->update(['joined_at' => now()]);
                } else {
                    $community->decrement('members_count');
                }
            }
        });

        static::deleted(function (CommunityMember $member): void {
            // Update community member count if was approved
            if ($member->is_approved) {
                $member->community->decrement('members_count');
            }

            Cache::forget("community.stats.{$member->community_id}");
            Cache::forget("user.stats.{$member->user_id}");
        });
    }

    /**
     * Get the community this membership belongs to.
     */
    public function community(): BelongsTo
    {
        return $this->belongsTo(Community::class);
    }

    /**
     * Get the user this membership belongs to.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the user who approved this membership.
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    // Scopes for optimized queries

    /**
     * Scope to get approved memberships.
     */
    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('is_approved', true);
    }

    /**
     * Scope to get pending memberships.
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->where('is_approved', false);
    }

    /**
     * Scope to get memberships by role.
     */
    public function scopeWithRole(Builder $query, string $role): Builder
    {
        return $query->where('role', $role);
    }

    /**
     * Scope to get member role memberships.
     */
    public function scopeMembers(Builder $query): Builder
    {
        return $query->where('role', 'member');
    }

    /**
     * Scope to get moderator role memberships.
     */
    public function scopeModerators(Builder $query): Builder
    {
        return $query->where('role', 'moderator');
    }

    /**
     * Scope to get admin role memberships.
     */
    public function scopeAdmins(Builder $query): Builder
    {
        return $query->where('role', 'admin');
    }

    /**
     * Scope to get staff (moderators and admins).
     */
    public function scopeStaff(Builder $query): Builder
    {
        return $query->whereIn('role', ['moderator', 'admin']);
    }

    /**
     * Scope to get memberships for a specific community.
     */
    public function scopeForCommunity(Builder $query, int $communityId): Builder
    {
        return $query->where('community_id', $communityId);
    }

    /**
     * Scope to get memberships for a specific user.
     */
    public function scopeForUser(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    /**
     * Scope to get recent memberships (last 30 days).
     */
    public function scopeRecent(Builder $query): Builder
    {
        return $query->where('created_at', '>=', now()->subDays(30));
    }

    /**
     * Scope to include user and community data.
     */
    public function scopeWithRelations(Builder $query): Builder
    {
        return $query->with([
            'user:id,name,email',
            'user.profile:id,user_id,display_name,avatar_url',
            'community:id,name,slug,avatar_url',
            'approver:id,name,email',
        ]);
    }

    // Helper methods

    /**
     * Check if membership is approved.
     */
    public function isApproved(): bool
    {
        return $this->is_approved;
    }

    /**
     * Check if membership is pending.
     */
    public function isPending(): bool
    {
        return !$this->is_approved;
    }

    /**
     * Check if user is a member (basic role).
     */
    public function isMember(): bool
    {
        return $this->role === 'member';
    }

    /**
     * Check if user is a moderator.
     */
    public function isModerator(): bool
    {
        return $this->role === 'moderator';
    }

    /**
     * Check if user is an admin.
     */
    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * Check if user is staff (moderator or admin).
     */
    public function isStaff(): bool
    {
        return in_array($this->role, ['moderator', 'admin']);
    }

    /**
     * Approve the membership.
     */
    public function approve(int $approvedBy = null): bool
    {
        if ($this->isApproved()) {
            return false;
        }

        return $this->update([
            'is_approved' => true,
            'approved_at' => now(),
            'approved_by' => $approvedBy,
            'joined_at' => now(),
        ]);
    }

    /**
     * Reject/unapprove the membership.
     */
    public function reject(): bool
    {
        if (!$this->isApproved()) {
            return false;
        }

        return $this->update([
            'is_approved' => false,
            'approved_at' => null,
            'approved_by' => null,
            'joined_at' => null,
        ]);
    }

    /**
     * Change the member's role.
     */
    public function changeRole(string $newRole): bool
    {
        if (!in_array($newRole, self::ROLES) || $this->role === $newRole) {
            return false;
        }

        return $this->update(['role' => $newRole]);
    }

    /**
     * Promote member to moderator.
     */
    public function promoteToModerator(): bool
    {
        return $this->changeRole('moderator');
    }

    /**
     * Promote member to admin.
     */
    public function promoteToAdmin(): bool
    {
        return $this->changeRole('admin');
    }

    /**
     * Demote to member role.
     */
    public function demoteToMember(): bool
    {
        return $this->changeRole('member');
    }

    /**
     * Get membership duration in days.
     */
    public function getMembershipDuration(): ?int
    {
        if (!$this->joined_at) {
            return null;
        }

        return $this->joined_at->diffInDays(now());
    }

    /**
     * Get role display name.
     */
    public function getRoleDisplayName(): string
    {
        return match ($this->role) {
            'member' => 'Member',
            'moderator' => 'Moderator',
            'admin' => 'Administrator',
            default => ucfirst($this->role),
        };
    }

    /**
     * Check if user can manage this membership.
     */
    public function canBeManaged(User $manager): bool
    {
        // System admin can manage anyone
        if ($manager->isAdmin()) {
            return true;
        }

        // Community admin can manage moderators and members
        $managerMembership = static::where('community_id', $this->community_id)
            ->where('user_id', $manager->id)
            ->where('is_approved', true)
            ->first();

        if ($managerMembership && $managerMembership->isAdmin()) {
            return !$this->isAdmin();
        }

        // Community moderator can manage members only
        if ($managerMembership && $managerMembership->isModerator()) {
            return $this->isMember();
        }

        return false;
    }

    /**
     * Find membership for user in community.
     */
    public static function findForUserInCommunity(int $userId, int $communityId): ?self
    {
        return static::where('user_id', $userId)
            ->where('community_id', $communityId)
            ->first();
    }

    /**
     * Check if user is member of community.
     */
    public static function userIsMemberOfCommunity(int $userId, int $communityId): bool
    {
        return static::where('user_id', $userId)
            ->where('community_id', $communityId)
            ->where('is_approved', true)
            ->exists();
    }

    /**
     * Get pending memberships count for community.
     */
    public static function getPendingCountForCommunity(int $communityId): int
    {
        return Cache::remember(
            "community.pending.memberships.{$communityId}",
            self::CACHE_TTL,
            fn () => static::where('community_id', $communityId)
                ->where('is_approved', false)
                ->count()
        );
    }

    /**
     * Get role distribution for community.
     */
    public static function getRoleDistributionForCommunity(int $communityId): array
    {
        return Cache::remember(
            "community.role.distribution.{$communityId}",
            self::CACHE_TTL,
            function () use ($communityId) {
                $distribution = [];
                foreach (self::ROLES as $role) {
                    $distribution[$role] = static::where('community_id', $communityId)
                        ->where('is_approved', true)
                        ->where('role', $role)
                        ->count();
                }
                return $distribution;
            }
        );
    }

    /**
     * Bulk approve memberships.
     */
    public static function bulkApprove(array $membershipIds, int $approvedBy = null): int
    {
        return static::whereIn('id', $membershipIds)
            ->where('is_approved', false)
            ->update([
                'is_approved' => true,
                'approved_at' => now(),
                'approved_by' => $approvedBy,
                'joined_at' => now(),
            ]);
    }

    /**
     * Bulk reject memberships.
     */
    public static function bulkReject(array $membershipIds): int
    {
        return static::whereIn('id', $membershipIds)
            ->where('is_approved', false)
            ->delete();
    }
}
