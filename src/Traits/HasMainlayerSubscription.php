<?php

namespace Mainlayer\Laravel\Traits;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Mainlayer\Laravel\Models\MainlayerSubscription;

/**
 * Attach Mainlayer subscription tracking to any model.
 *
 * Usage:
 *   class User extends Model {
 *       use HasMainlayerSubscription;
 *   }
 *
 * Then access via:
 *   $user->active_subscription
 *   $user->active_subscription?
 *   $user->mainlayer_entitlements
 *   $user->entitled_to?('res_api_v1')
 *   $user->sync_mainlayer_subscription!(wallet: $wallet)
 */
trait HasMainlayerSubscription
{
    /**
     * Get all Mainlayer subscriptions for this model.
     */
    public function mainlayerSubscriptions(): HasMany
    {
        return $this->hasMany(
            MainlayerSubscription::class,
            'subscriber_id',
            $this->getKeyName()
        );
    }

    /**
     * Get the most recent active subscription, or null.
     *
     * @return \Mainlayer\Laravel\Models\MainlayerSubscription|null
     */
    public function getActiveSubscription(): ?MainlayerSubscription
    {
        return $this->mainlayerSubscriptions()
            ->where('status', 'active')
            ->orderByDesc('created_at')
            ->first();
    }

    /**
     * Check if this model has at least one active subscription.
     */
    public function hasActiveSubscription(): bool
    {
        return $this->mainlayerSubscriptions()
            ->where('status', 'active')
            ->exists();
    }

    /**
     * Get all resource IDs this model is entitled to via active subscriptions.
     *
     * @return array<string>
     */
    public function getMainlayerEntitlements(): array
    {
        return $this->mainlayerSubscriptions()
            ->where('status', 'active')
            ->distinct('resource_id')
            ->pluck('resource_id')
            ->toArray();
    }

    /**
     * Check if this model is entitled to a specific resource.
     *
     * @param  string  $resourceId  The resource to check entitlement for
     * @return bool
     */
    public function isEntitledTo(string $resourceId): bool
    {
        return in_array($resourceId, $this->getMainlayerEntitlements(), true);
    }

    /**
     * Sync subscription state from Mainlayer API.
     *
     * Checks the current entitlement status and creates/updates a local
     * subscription record accordingly. Returns the subscription if active,
     * or null if inactive.
     *
     * @param  string  $wallet  The payer wallet identifier
     * @param  string|null  $resourceId  Limit sync to one resource
     * @return \Mainlayer\Laravel\Models\MainlayerSubscription|null
     *
     * @throws \Mainlayer\Laravel\Exceptions\MainlayerApiException
     * @throws \Mainlayer\Laravel\Exceptions\MainlayerAuthException
     */
    public function syncMainlayerSubscription(string $wallet, ?string $resourceId = null): ?MainlayerSubscription
    {
        $client = app('mainlayer');
        $rid = $resourceId;

        try {
            $result = $client->checkEntitlement($wallet, $rid);
            $isActive = (bool) ($result['valid'] ?? false);
        } catch (\Throwable $e) {
            // Log the error but don't fail the sync
            \Illuminate\Support\Facades\Log::warning(
                'Mainlayer subscription sync failed',
                ['wallet' => $wallet, 'resource' => $rid, 'error' => $e->getMessage()]
            );
            return null;
        }

        $subscription = $this->mainlayerSubscriptions()->updateOrCreate(
            ['wallet' => $wallet, 'resource_id' => $rid],
            [
                'status' => $isActive ? 'active' : 'inactive',
                'entitlement_id' => $result['entitlement_id'] ?? null,
                'expires_at' => isset($result['expires_at']) ? \Carbon\Carbon::parse($result['expires_at']) : null,
                'synced_at' => now(),
            ]
        );

        return $isActive ? $subscription : null;
    }

    /**
     * Accessor: get active subscription via property access.
     */
    public function getActiveSubscriptionAttribute(): ?MainlayerSubscription
    {
        return $this->getActiveSubscription();
    }

    /**
     * Accessor: check active subscription via property access.
     */
    public function getHasActiveSubscriptionAttribute(): bool
    {
        return $this->hasActiveSubscription();
    }

    /**
     * Accessor: get entitlements via property access.
     */
    public function getMainlayerEntitlementsAttribute(): array
    {
        return $this->getMainlayerEntitlements();
    }
}
