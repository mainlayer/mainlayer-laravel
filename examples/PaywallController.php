<?php

namespace App\Http\Controllers\Examples;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Mainlayer\Laravel\Facades\Mainlayer;

/**
 * Example controller demonstrating Mainlayer payment gating.
 *
 * This shows how to:
 * 1. Protect routes with the middleware
 * 2. Manually check entitlements
 * 3. Create payment sessions
 * 4. Handle payment flows
 */
class PaywallController extends Controller
{
    /**
     * Demonstrate a protected endpoint (using middleware).
     *
     * Add to routes:
     *   Route::middleware('mainlayer')->get('/api/premium', [PaywallController::class, 'premium']);
     */
    public function premium(Request $request): JsonResponse
    {
        // The middleware already verified the entitlement.
        // Access the entitlement info from the request:
        $entitlement = $request->attributes->get('mainlayer_entitlement');

        return response()->json([
            'message' => 'Welcome to premium content!',
            'entitlement_id' => $entitlement['entitlement_id'],
            'expires_at' => $entitlement['expires_at'],
            'premium_data' => [
                'title' => 'Exclusive Content',
                'value' => 'This content is restricted to paying users.',
            ],
        ]);
    }

    /**
     * Check if a user is entitled to access a resource (manual check).
     *
     * Route: POST /api/check-access
     * Body: { "resource_id": "res_api_v1", "token": "ent_..." }
     */
    public function checkAccess(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'resource_id' => 'required|string',
            'token' => 'required|string',
        ]);

        try {
            $result = Mainlayer::checkEntitlement(
                $validated['token'],
                $validated['resource_id']
            );

            return response()->json([
                'valid' => $result['valid'],
                'entitlement_id' => $result['entitlement_id'] ?? null,
                'expires_at' => $result['expires_at'] ?? null,
                'message' => $result['valid']
                    ? 'Entitlement is valid.'
                    : 'Entitlement is not valid or has expired.',
            ]);
        } catch (\Exception $e) {
            return response()->json(
                ['error' => $e->getMessage()],
                500
            );
        }
    }

    /**
     * Create a payment session for a user to purchase access.
     *
     * Route: POST /api/purchase
     * Body: { "resource_id": "res_api_v1" }
     * Returns: { "session_id": "...", "payment_url": "https://pay.mainlayer.fr/..." }
     */
    public function createPayment(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'resource_id' => 'required|string',
            'amount' => 'nullable|integer|min:100',
            'currency' => 'nullable|string|size:3',
        ]);

        try {
            $session = Mainlayer::createPaymentSession([
                'resource' => $validated['resource_id'],
                'amount' => $validated['amount'] ?? 10000, // $100 in cents
                'currency' => $validated['currency'] ?? 'USD',
                'metadata' => [
                    'user_id' => $request->user()?->id,
                    'created_at' => now()->toIso8601String(),
                ],
            ]);

            return response()->json([
                'session_id' => $session['session_id'],
                'payment_url' => $session['payment_url'],
                'expires_at' => $session['expires_at'],
            ]);
        } catch (\Exception $e) {
            return response()->json(
                ['error' => $e->getMessage()],
                500
            );
        }
    }

    /**
     * Get payment status.
     *
     * Route: GET /api/payment/{session_id}
     */
    public function paymentStatus(Request $request, string $sessionId): JsonResponse
    {
        try {
            $session = Mainlayer::get("/v1/sessions/{$sessionId}");

            return response()->json([
                'session_id' => $session['session_id'],
                'status' => $session['status'] ?? 'unknown',
                'entitlement_id' => $session['entitlement_id'] ?? null,
                'expires_at' => $session['expires_at'] ?? null,
            ]);
        } catch (\Exception $e) {
            return response()->json(
                ['error' => $e->getMessage()],
                500
            );
        }
    }

    /**
     * List all entitlements for the authenticated account.
     *
     * Route: GET /api/entitlements
     */
    public function listEntitlements(Request $request): JsonResponse
    {
        try {
            $entitlements = Mainlayer::listEntitlements([
                'status' => $request->query('status', 'active'),
                'page' => $request->query('page', 1),
                'per_page' => $request->query('per_page', 20),
            ]);

            return response()->json($entitlements);
        } catch (\Exception $e) {
            return response()->json(
                ['error' => $e->getMessage()],
                500
            );
        }
    }
}
