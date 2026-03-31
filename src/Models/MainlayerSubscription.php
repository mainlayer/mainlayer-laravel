<?php

namespace Mainlayer\Laravel\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Local cache of a user's Mainlayer subscription state.
 *
 * @property int         $id
 * @property int         $subscriber_id  Foreign key to the subscriber model
 * @property string      $wallet         Payer wallet identifier
 * @property string      $resource_id    Mainlayer resource ID
 * @property string      $status         'active' | 'inactive'
 * @property string|null $entitlement_id Mainlayer entitlement UUID
 * @property Carbon|null $expires_at     Entitlement expiration timestamp
 * @property Carbon|null $synced_at      Last sync time from API
 * @property Carbon      $created_at
 * @property Carbon      $updated_at
 */
class MainlayerSubscription extends Model
{
    protected $table = 'mainlayer_subscriptions';

    protected $fillable = [
        'subscriber_id',
        'wallet',
        'resource_id',
        'status',
        'entitlement_id',
        'expires_at',
        'synced_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'synced_at' => 'datetime',
    ];

    // -------------------------------------------------------------------------
    // Scopes
    // -------------------------------------------------------------------------

    /**
     * Filter to active subscriptions only.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    /**
     * Filter to inactive subscriptions only.
     */
    public function scopeInactive(Builder $query): Builder
    {
        return $query->where('status', 'inactive');
    }

    /**
     * Filter to a specific resource.
     */
    public function scopeForResource(Builder $query, string $resourceId): Builder
    {
        return $query->where('resource_id', $resourceId);
    }

    /**
     * Filter to a specific wallet.
     */
    public function scopeForWallet(Builder $query, string $wallet): Builder
    {
        return $query->where('wallet', $wallet);
    }

    /**
     * Filter to subscriptions that expire within N days.
     */
    public function scopeExpiringWithin(Builder $query, int $days = 7): Builder
    {
        $from = now();
        $to = now()->addDays($days);

        return $query->whereBetween('expires_at', [$from, $to]);
    }

    /**
     * Filter to subscriptions that have expired.
     */
    public function scopeExpired(Builder $query): Builder
    {
        return $query->whereNotNull('expires_at')
            ->where('expires_at', '<', now());
    }

    /**
     * Filter to subscriptions that have not been synced recently.
     */
    public function scopeStalerThan(Builder $query, int $minutes = 60): Builder
    {
        return $query->where(function ($q) use ($minutes) {
            $q->whereNull('synced_at')
              ->orWhere('synced_at', '<', now()->subMinutes($minutes));
        });
    }

    // -------------------------------------------------------------------------
    // Accessors / Instance Methods
    // -------------------------------------------------------------------------

    /**
     * Check if this subscription is currently active.
     */
    public function isActive(): bool
    {
        return $this->status === 'active' && ! $this->hasExpired();
    }

    /**
     * Check if this subscription has expired.
     */
    public function hasExpired(): bool
    {
        return $this->expires_at && $this->expires_at->isPast();
    }

    /**
     * Check if this subscription is expiring soon (within 7 days).
     */
    public function isExpiringWithin(int $days = 7): bool
    {
        if (! $this->expires_at) {
            return false;
        }

        return $this->expires_at->isBetween(now(), now()->addDays($days));
    }

    /**
     * Get the number of days until expiration, or null if no expiration.
     */
    public function daysUntilExpiration(): ?int
    {
        if (! $this->expires_at) {
            return null;
        }

        return (int) now()->diffInDays($this->expires_at, false);
    }

    /**
     * Check if this subscription needs to be refreshed from the API.
     */
    public function isStale(int $minutes = 60): bool
    {
        if (! $this->synced_at) {
            return true;
        }

        return $this->synced_at->diffInMinutes(now()) > $minutes;
    }

    // -------------------------------------------------------------------------
    // Mutators
    // -------------------------------------------------------------------------

    /**
     * Ensure resource_id is lowercase when storing.
     */
    protected function setResourceIdAttribute(string $value): void
    {
        $this->attributes['resource_id'] = strtolower($value);
    }

    /**
     * Ensure wallet is lowercase when storing.
     */
    protected function setWalletAttribute(string $value): void
    {
        $this->attributes['wallet'] = strtolower($value);
    }
}
