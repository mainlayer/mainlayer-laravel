<?php

namespace Mainlayer\Laravel\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Mainlayer\Laravel\Exceptions\MainlayerAuthException;
use Mainlayer\Laravel\Exceptions\MainlayerConnectionException;
use Mainlayer\Laravel\MainlayerClient;
use Mainlayer\Laravel\Models\Entitlement;
use Symfony\Component\HttpFoundation\Response;

class RequireMainlayerPayment
{
    public function __construct(
        protected MainlayerClient $client
    ) {}

    /**
     * Handle an incoming request.
     *
     * Extracts an entitlement token from the configured header (default:
     * X-Mainlayer-Entitlement), verifies it against the Mainlayer API, and
     * either passes the request through or returns a 402 Payment Required.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     * @param  string|null  $resource  Optional resource identifier to scope the entitlement check.
     */
    public function handle(Request $request, Closure $next, ?string $resource = null): Response
    {
        $headerName = config('mainlayer.middleware.header', 'X-Mainlayer-Entitlement');
        $token = $request->header($headerName);

        if (empty($token)) {
            return $this->paymentRequired('Missing entitlement token.');
        }

        try {
            $result = $this->resolveEntitlement($token, $resource);
        } catch (MainlayerAuthException $e) {
            return $this->paymentRequired('Invalid API credentials.');
        } catch (MainlayerConnectionException $e) {
            Log::warning('Mainlayer: could not reach API during middleware check.', [
                'error' => $e->getMessage(),
            ]);

            // Fail open with a warning when the API is unreachable, so a
            // transient outage does not block all protected routes. Set
            // MAINLAYER_FAIL_OPEN=false in .env to reverse this behaviour.
            if (! config('mainlayer.fail_open', true)) {
                return $this->paymentRequired('Unable to verify entitlement. Please try again.');
            }

            return $next($request);
        } catch (\Throwable $e) {
            Log::error('Mainlayer: unexpected error during entitlement check.', [
                'error' => $e->getMessage(),
            ]);

            return $this->paymentRequired('Entitlement verification failed.');
        }

        if (! ($result['valid'] ?? false)) {
            return $this->paymentRequired('Entitlement is not valid or has expired.');
        }

        // Attach entitlement metadata to the request for downstream use.
        $request->attributes->set('mainlayer_entitlement', $result);

        return $next($request);
    }

    /**
     * Resolve an entitlement via cache or live API call.
     *
     * @return array{valid: bool, entitlement_id: string|null, expires_at: string|null, metadata: array}
     */
    protected function resolveEntitlement(string $token, ?string $resource): array
    {
        $driver = config('mainlayer.cache_driver', 'cache');
        $ttl = (int) config('mainlayer.cache_ttl', 60);

        if ($driver === 'none' || $ttl === 0) {
            return $this->client->checkEntitlement($token, $resource);
        }

        $cacheKey = $this->buildCacheKey($token, $resource);

        if ($driver === 'database') {
            return $this->resolveFromDatabase($token, $resource, $ttl);
        }

        // Default: use Laravel's cache store.
        return Cache::remember($cacheKey, $ttl, function () use ($token, $resource) {
            return $this->client->checkEntitlement($token, $resource);
        });
    }

    /**
     * Resolve an entitlement using the local database cache.
     *
     * @return array
     */
    protected function resolveFromDatabase(string $token, ?string $resource, int $ttl): array
    {
        $record = Entitlement::findByToken($token, $resource);

        if ($record && ! $record->isExpired()) {
            return $record->toEntitlementArray();
        }

        $result = $this->client->checkEntitlement($token, $resource);

        Entitlement::upsertFromApiResponse($token, $resource, $result, $ttl);

        return $result;
    }

    /**
     * Build a unique cache key for a token + resource combination.
     */
    protected function buildCacheKey(string $token, ?string $resource): string
    {
        return 'mainlayer_entitlement_' . hash('sha256', $token . '|' . ($resource ?? ''));
    }

    /**
     * Return a 402 Payment Required JSON response.
     */
    protected function paymentRequired(string $reason = ''): Response
    {
        $status = config('mainlayer.middleware.http_status', 402);
        $message = config('mainlayer.middleware.message', 'Payment Required.');

        return response()->json([
            'error' => 'payment_required',
            'message' => $message,
            'reason' => $reason,
        ], $status);
    }
}
