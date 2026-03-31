<?php

namespace App\Http\Controllers\Examples;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Mainlayer\Laravel\Traits\HasMainlayerSubscription;

/**
 * Example controller demonstrating user subscription management.
 *
 * Shows how to:
 * 1. Track subscriptions on models using the trait
 * 2. Check subscription status
 * 3. Sync subscriptions from the API
 * 4. Get entitlements
 */
class SubscriptionController extends Controller
{
    /**
     * Get the authenticated user's subscription status.
     *
     * Route: GET /api/user/subscription
     */
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'user_id' => $user->id,
            'has_active_subscription' => $user->hasActiveSubscription(),
            'active_subscription' => $user->getActiveSubscription()?->only([
                'id',
                'wallet',
                'resource_id',
                'status',
                'entitlement_id',
                'expires_at',
                'synced_at',
            ]),
            'entitlements' => $user->getMainlayerEntitlements(),
            'all_subscriptions' => $user->mainlayerSubscriptions()
                ->with(['mainlayerSubscriptions'])
                ->get()
                ->map(fn($sub) => $sub->only([
                    'id',
                    'wallet',
                    'resource_id',
                    'status',
                    'expires_at',
                ])),
        ]);
    }

    /**
     * Check if user is entitled to a specific resource.
     *
     * Route: GET /api/user/entitled/{resourceId}
     */
    public function checkEntitlement(Request $request, string $resourceId): JsonResponse
    {
        $user = $request->user();
        $isEntitled = $user->isEntitledTo($resourceId);

        return response()->json([
            'user_id' => $user->id,
            'resource_id' => $resourceId,
            'is_entitled' => $isEntitled,
            'message' => $isEntitled
                ? "User has access to {$resourceId}."
                : "User does not have access to {$resourceId}.",
        ]);
    }

    /**
     * Sync a user's subscription state with Mainlayer.
     *
     * Route: POST /api/user/sync-subscription
     * Body: { "wallet": "0x...", "resource_id": "res_api_v1" (optional) }
     */
    public function sync(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'wallet' => 'required|string|min:5',
            'resource_id' => 'nullable|string',
        ]);

        try {
            $subscription = $user->syncMainlayerSubscription(
                $validated['wallet'],
                $validated['resource_id']
            );

            return response()->json([
                'synced' => true,
                'subscription' => $subscription?->only([
                    'id',
                    'wallet',
                    'resource_id',
                    'status',
                    'entitlement_id',
                    'expires_at',
                    'synced_at',
                ]),
                'message' => $subscription
                    ? 'Subscription is now active.'
                    : 'Subscription is inactive or user is not entitled.',
            ]);
        } catch (\Exception $e) {
            return response()->json(
                ['error' => $e->getMessage()],
                500
            );
        }
    }

    /**
     * Get subscriptions expiring soon.
     *
     * Route: GET /api/user/subscriptions/expiring?days=7
     */
    public function expiringSoon(Request $request): JsonResponse
    {
        $days = (int) $request->query('days', 7);
        $user = $request->user();

        $expiring = $user->mainlayerSubscriptions()
            ->expiringWithin($days)
            ->get()
            ->map(fn($sub) => [
                'id' => $sub->id,
                'resource_id' => $sub->resource_id,
                'expires_at' => $sub->expires_at,
                'days_until_expiration' => $sub->daysUntilExpiration(),
                'status' => $sub->status,
            ]);

        return response()->json([
            'user_id' => $user->id,
            'expiring_within_days' => $days,
            'count' => $expiring->count(),
            'subscriptions' => $expiring,
        ]);
    }

    /**
     * List all of a user's subscriptions by resource.
     *
     * Route: GET /api/user/subscriptions/by-resource
     */
    public function byResource(Request $request): JsonResponse
    {
        $user = $request->user();

        $grouped = $user->mainlayerSubscriptions()
            ->get()
            ->groupBy('resource_id')
            ->map(fn($subs) => [
                'total' => $subs->count(),
                'active' => $subs->where('status', 'active')->count(),
                'inactive' => $subs->where('status', 'inactive')->count(),
                'subscriptions' => $subs->map(fn($sub) => $sub->only([
                    'id',
                    'wallet',
                    'status',
                    'expires_at',
                    'synced_at',
                ])),
            ]);

        return response()->json([
            'user_id' => $user->id,
            'resources' => $grouped,
        ]);
    }

    /**
     * List active subscriptions for a resource across all users.
     *
     * Route: GET /api/subscriptions/resource/{resourceId}
     * (Protected admin endpoint)
     */
    public function byResourceAdmin(Request $request, string $resourceId): JsonResponse
    {
        // Only admins should access this
        $this->authorize('viewAny', 'Mainlayer\\Subscription');

        $subscriptions = \Mainlayer\Laravel\Models\MainlayerSubscription::query()
            ->forResource($resourceId)
            ->active()
            ->get()
            ->map(fn($sub) => [
                'id' => $sub->id,
                'subscriber_id' => $sub->subscriber_id,
                'wallet' => $sub->wallet,
                'status' => $sub->status,
                'expires_at' => $sub->expires_at,
                'synced_at' => $sub->synced_at,
            ]);

        return response()->json([
            'resource_id' => $resourceId,
            'total_active' => $subscriptions->count(),
            'subscriptions' => $subscriptions,
        ]);
    }
}
