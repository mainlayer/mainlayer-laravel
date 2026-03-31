<?php

namespace Mainlayer\Laravel;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\ServerException;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Log;
use Mainlayer\Laravel\Exceptions\MainlayerApiException;
use Mainlayer\Laravel\Exceptions\MainlayerAuthException;
use Mainlayer\Laravel\Exceptions\MainlayerConnectionException;

class MainlayerClient
{
    protected Client $http;

    protected string $baseUrl;

    protected string $apiKey;

    protected int $timeout;

    protected int $retries;

    protected int $retryDelay;

    protected bool $loggingEnabled;

    protected ?string $logChannel;

    public function __construct(array $config = [])
    {
        $this->baseUrl = rtrim($config['base_url'] ?? config('mainlayer.base_url', 'https://api.mainlayer.xyz'), '/');
        $this->apiKey = $config['api_key'] ?? config('mainlayer.api_key', '');
        $this->timeout = (int) ($config['timeout'] ?? config('mainlayer.timeout', 30));
        $this->retries = (int) ($config['retries'] ?? config('mainlayer.retries', 2));
        $this->retryDelay = (int) ($config['retry_delay'] ?? config('mainlayer.retry_delay', 100));
        $this->loggingEnabled = (bool) ($config['logging']['enabled'] ?? config('mainlayer.logging.enabled', false));
        $this->logChannel = $config['logging']['channel'] ?? config('mainlayer.logging.channel');

        $this->http = $this->buildClient();
    }

    /**
     * Check whether a given entitlement token grants access.
     *
     * @param  string  $token  The entitlement token to verify.
     * @param  string|null  $resource  Optional resource identifier to scope the check.
     * @return array{valid: bool, entitlement_id: string|null, expires_at: string|null, metadata: array}
     *
     * @throws MainlayerApiException
     * @throws MainlayerAuthException
     * @throws MainlayerConnectionException
     */
    public function checkEntitlement(string $token, ?string $resource = null): array
    {
        $payload = ['token' => $token];

        if ($resource !== null) {
            $payload['resource'] = $resource;
        }

        return $this->post('/v1/entitlements/check', $payload);
    }

    /**
     * Retrieve details about an entitlement by its ID.
     *
     * @param  string  $entitlementId  The entitlement UUID.
     * @return array
     *
     * @throws MainlayerApiException
     * @throws MainlayerAuthException
     * @throws MainlayerConnectionException
     */
    public function getEntitlement(string $entitlementId): array
    {
        return $this->get("/v1/entitlements/{$entitlementId}");
    }

    /**
     * List all entitlements for the authenticated account.
     *
     * @param  array  $filters  Optional query filters (status, resource, page, per_page).
     * @return array
     *
     * @throws MainlayerApiException
     * @throws MainlayerAuthException
     * @throws MainlayerConnectionException
     */
    public function listEntitlements(array $filters = []): array
    {
        return $this->get('/v1/entitlements', $filters);
    }

    /**
     * Revoke an entitlement.
     *
     * @param  string  $entitlementId  The entitlement UUID.
     * @return array
     *
     * @throws MainlayerApiException
     * @throws MainlayerAuthException
     * @throws MainlayerConnectionException
     */
    public function revokeEntitlement(string $entitlementId): array
    {
        return $this->delete("/v1/entitlements/{$entitlementId}");
    }

    /**
     * Create a payment session for a resource.
     *
     * @param  array  $data  Session creation parameters (resource, amount, currency, metadata).
     * @return array{session_id: string, payment_url: string, expires_at: string}
     *
     * @throws MainlayerApiException
     * @throws MainlayerAuthException
     * @throws MainlayerConnectionException
     */
    public function createPaymentSession(array $data): array
    {
        return $this->post('/v1/sessions', $data);
    }

    /**
     * Retrieve usage metrics for the authenticated account.
     *
     * @param  array  $filters  Optional filters (from, to, resource).
     * @return array
     *
     * @throws MainlayerApiException
     * @throws MainlayerAuthException
     * @throws MainlayerConnectionException
     */
    public function getUsage(array $filters = []): array
    {
        return $this->get('/v1/usage', $filters);
    }

    /**
     * Perform a GET request to the Mainlayer API.
     */
    public function get(string $path, array $query = []): array
    {
        return $this->request('GET', $path, ['query' => $query]);
    }

    /**
     * Perform a POST request to the Mainlayer API.
     */
    public function post(string $path, array $data = []): array
    {
        return $this->request('POST', $path, ['json' => $data]);
    }

    /**
     * Perform a DELETE request to the Mainlayer API.
     */
    public function delete(string $path): array
    {
        return $this->request('DELETE', $path);
    }

    /**
     * Execute an HTTP request and handle errors uniformly.
     *
     * @throws MainlayerApiException
     * @throws MainlayerAuthException
     * @throws MainlayerConnectionException
     */
    protected function request(string $method, string $path, array $options = []): array
    {
        $url = $this->baseUrl . $path;

        $this->logRequest($method, $url, $options);

        try {
            $response = $this->http->request($method, $url, $options);
            $body = json_decode((string) $response->getBody(), true) ?? [];

            $this->logResponse($response->getStatusCode(), $body);

            return $body;
        } catch (ClientException $e) {
            $status = $e->getResponse()->getStatusCode();
            $body = json_decode((string) $e->getResponse()->getBody(), true) ?? [];
            $message = $body['message'] ?? $e->getMessage();

            if ($status === 401 || $status === 403) {
                throw new MainlayerAuthException($message, $status, $e);
            }

            throw new MainlayerApiException($message, $status, $body, $e);
        } catch (ServerException $e) {
            $status = $e->getResponse()->getStatusCode();
            $body = json_decode((string) $e->getResponse()->getBody(), true) ?? [];
            $message = $body['message'] ?? 'Mainlayer API server error';

            throw new MainlayerApiException($message, $status, $body, $e);
        } catch (ConnectException $e) {
            throw new MainlayerConnectionException(
                'Could not connect to the Mainlayer API: ' . $e->getMessage(),
                0,
                $e
            );
        }
    }

    /**
     * Build the Guzzle HTTP client with retry middleware.
     */
    protected function buildClient(): Client
    {
        $stack = HandlerStack::create();

        if ($this->retries > 0) {
            $stack->push($this->retryMiddleware());
        }

        return new Client([
            'handler' => $stack,
            'timeout' => $this->timeout,
            'headers' => [
                'Authorization' => 'Bearer ' . $this->apiKey,
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
                'User-Agent' => 'mainlayer-laravel/' . MainlayerServiceProvider::VERSION,
            ],
        ]);
    }

    /**
     * Build a Guzzle retry middleware for transient failures.
     */
    protected function retryMiddleware(): callable
    {
        return Middleware::retry(
            function (int $retries, Request $request, ?Response $response, ?\Throwable $exception) {
                if ($retries >= $this->retries) {
                    return false;
                }

                if ($exception instanceof ConnectException) {
                    return true;
                }

                if ($response && $response->getStatusCode() >= 500) {
                    return true;
                }

                return false;
            },
            function (int $retries) {
                return $this->retryDelay * $retries;
            }
        );
    }

    /**
     * Log an outgoing API request if logging is enabled.
     */
    protected function logRequest(string $method, string $url, array $options): void
    {
        if (! $this->loggingEnabled) {
            return;
        }

        $logger = $this->logChannel ? Log::channel($this->logChannel) : Log::getFacadeRoot();
        $logger->debug('Mainlayer API request', [
            'method' => $method,
            'url' => $url,
            'query' => $options['query'] ?? [],
        ]);
    }

    /**
     * Log an API response if logging is enabled.
     */
    protected function logResponse(int $status, array $body): void
    {
        if (! $this->loggingEnabled) {
            return;
        }

        $logger = $this->logChannel ? Log::channel($this->logChannel) : Log::getFacadeRoot();
        $logger->debug('Mainlayer API response', [
            'status' => $status,
            'body' => $body,
        ]);
    }

    /**
     * Swap the underlying Guzzle client (useful for testing).
     */
    public function setHttpClient(Client $client): static
    {
        $this->http = $client;

        return $this;
    }
}
