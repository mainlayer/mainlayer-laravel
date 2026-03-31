<?php

namespace Mainlayer\Laravel\Tests\Unit;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\ServerException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Mainlayer\Laravel\Exceptions\MainlayerApiException;
use Mainlayer\Laravel\Exceptions\MainlayerAuthException;
use Mainlayer\Laravel\Exceptions\MainlayerConnectionException;
use Mainlayer\Laravel\MainlayerClient;
use Mainlayer\Laravel\Tests\TestCase;

class MainlayerClientTest extends TestCase
{
    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    protected function makeClient(array $responses, array $config = []): MainlayerClient
    {
        $mock = new MockHandler($responses);
        $stack = HandlerStack::create($mock);
        $http = new Client(['handler' => $stack]);

        $client = new MainlayerClient(array_merge([
            'api_key' => 'test-key',
            'base_url' => 'https://api.mainlayer.xyz',
            'timeout' => 5,
            'retries' => 0,
            'retry_delay' => 0,
            'logging' => ['enabled' => false],
        ], $config));

        $client->setHttpClient($http);

        return $client;
    }

    protected function jsonResponse(array $data, int $status = 200): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], json_encode($data));
    }

    // -------------------------------------------------------------------------
    // checkEntitlement
    // -------------------------------------------------------------------------

    public function test_check_entitlement_returns_valid_result(): void
    {
        $client = $this->makeClient([
            $this->jsonResponse([
                'valid' => true,
                'entitlement_id' => 'ent_abc123',
                'expires_at' => '2026-12-31T00:00:00Z',
                'metadata' => ['plan' => 'pro'],
            ]),
        ]);

        $result = $client->checkEntitlement('tok_test');

        $this->assertTrue($result['valid']);
        $this->assertSame('ent_abc123', $result['entitlement_id']);
        $this->assertSame('2026-12-31T00:00:00Z', $result['expires_at']);
        $this->assertSame(['plan' => 'pro'], $result['metadata']);
    }

    public function test_check_entitlement_returns_invalid_result(): void
    {
        $client = $this->makeClient([
            $this->jsonResponse([
                'valid' => false,
                'entitlement_id' => null,
                'expires_at' => null,
                'metadata' => [],
            ]),
        ]);

        $result = $client->checkEntitlement('tok_invalid');

        $this->assertFalse($result['valid']);
    }

    public function test_check_entitlement_with_resource_scope(): void
    {
        $client = $this->makeClient([
            $this->jsonResponse(['valid' => true, 'entitlement_id' => 'ent_xyz']),
        ]);

        $result = $client->checkEntitlement('tok_test', 'api.inference');

        $this->assertTrue($result['valid']);
    }

    // -------------------------------------------------------------------------
    // getEntitlement
    // -------------------------------------------------------------------------

    public function test_get_entitlement_returns_details(): void
    {
        $client = $this->makeClient([
            $this->jsonResponse([
                'id' => 'ent_abc123',
                'status' => 'active',
                'created_at' => '2026-01-01T00:00:00Z',
            ]),
        ]);

        $result = $client->getEntitlement('ent_abc123');

        $this->assertSame('ent_abc123', $result['id']);
        $this->assertSame('active', $result['status']);
    }

    // -------------------------------------------------------------------------
    // listEntitlements
    // -------------------------------------------------------------------------

    public function test_list_entitlements_returns_paginated_data(): void
    {
        $client = $this->makeClient([
            $this->jsonResponse([
                'data' => [
                    ['id' => 'ent_1', 'status' => 'active'],
                    ['id' => 'ent_2', 'status' => 'expired'],
                ],
                'total' => 2,
                'page' => 1,
            ]),
        ]);

        $result = $client->listEntitlements(['status' => 'active', 'page' => 1]);

        $this->assertCount(2, $result['data']);
        $this->assertSame(2, $result['total']);
    }

    // -------------------------------------------------------------------------
    // revokeEntitlement
    // -------------------------------------------------------------------------

    public function test_revoke_entitlement_returns_success(): void
    {
        $client = $this->makeClient([
            $this->jsonResponse(['revoked' => true, 'id' => 'ent_abc123']),
        ]);

        $result = $client->revokeEntitlement('ent_abc123');

        $this->assertTrue($result['revoked']);
    }

    // -------------------------------------------------------------------------
    // createPaymentSession
    // -------------------------------------------------------------------------

    public function test_create_payment_session_returns_url(): void
    {
        $client = $this->makeClient([
            $this->jsonResponse([
                'session_id' => 'sess_xyz',
                'payment_url' => 'https://pay.mainlayer.xyz/sess_xyz',
                'expires_at' => '2026-06-01T00:00:00Z',
            ]),
        ]);

        $result = $client->createPaymentSession([
            'resource' => 'api.inference',
            'amount' => 100,
            'currency' => 'usd',
        ]);

        $this->assertSame('sess_xyz', $result['session_id']);
        $this->assertStringStartsWith('https://', $result['payment_url']);
    }

    // -------------------------------------------------------------------------
    // getUsage
    // -------------------------------------------------------------------------

    public function test_get_usage_returns_metrics(): void
    {
        $client = $this->makeClient([
            $this->jsonResponse([
                'total_requests' => 1500,
                'total_amount' => 75.00,
                'period' => '2026-03',
            ]),
        ]);

        $result = $client->getUsage(['from' => '2026-03-01']);

        $this->assertSame(1500, $result['total_requests']);
    }

    // -------------------------------------------------------------------------
    // Error handling
    // -------------------------------------------------------------------------

    public function test_throws_mainlayer_auth_exception_on_401(): void
    {
        $this->expectException(MainlayerAuthException::class);

        $request = new Request('POST', 'https://api.mainlayer.xyz/v1/entitlements/check');
        $response = $this->jsonResponse(['message' => 'Unauthorized'], 401);

        $client = $this->makeClient([
            new ClientException('Unauthorized', $request, $response),
        ]);

        $client->checkEntitlement('tok_test');
    }

    public function test_throws_mainlayer_auth_exception_on_403(): void
    {
        $this->expectException(MainlayerAuthException::class);

        $request = new Request('POST', 'https://api.mainlayer.xyz/v1/entitlements/check');
        $response = $this->jsonResponse(['message' => 'Forbidden'], 403);

        $client = $this->makeClient([
            new ClientException('Forbidden', $request, $response),
        ]);

        $client->checkEntitlement('tok_test');
    }

    public function test_throws_mainlayer_api_exception_on_422(): void
    {
        $this->expectException(MainlayerApiException::class);

        $request = new Request('POST', 'https://api.mainlayer.xyz/v1/entitlements/check');
        $response = $this->jsonResponse(['message' => 'Validation failed'], 422);

        $client = $this->makeClient([
            new ClientException('Validation failed', $request, $response),
        ]);

        $client->checkEntitlement('');
    }

    public function test_throws_mainlayer_api_exception_on_500(): void
    {
        $this->expectException(MainlayerApiException::class);

        $request = new Request('POST', 'https://api.mainlayer.xyz/v1/entitlements/check');
        $response = $this->jsonResponse(['message' => 'Internal Server Error'], 500);

        $client = $this->makeClient([
            new ServerException('Internal Server Error', $request, $response),
        ]);

        $client->checkEntitlement('tok_test');
    }

    public function test_throws_mainlayer_connection_exception_on_network_error(): void
    {
        $this->expectException(MainlayerConnectionException::class);

        $request = new Request('POST', 'https://api.mainlayer.xyz/v1/entitlements/check');

        $client = $this->makeClient([
            new ConnectException('Connection refused', $request),
        ]);

        $client->checkEntitlement('tok_test');
    }

    public function test_api_exception_exposes_status_code(): void
    {
        $request = new Request('GET', 'https://api.mainlayer.xyz/v1/entitlements/ent_bad');
        $response = $this->jsonResponse(['message' => 'Not Found'], 404);

        $client = $this->makeClient([
            new ClientException('Not Found', $request, $response),
        ]);

        try {
            $client->getEntitlement('ent_bad');
            $this->fail('Expected MainlayerApiException');
        } catch (MainlayerApiException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }
    }

    public function test_api_exception_exposes_response_body(): void
    {
        $request = new Request('GET', 'https://api.mainlayer.xyz/v1/entitlements/ent_bad');
        $body = ['message' => 'Not Found', 'code' => 'not_found'];
        $response = $this->jsonResponse($body, 404);

        $client = $this->makeClient([
            new ClientException('Not Found', $request, $response),
        ]);

        try {
            $client->getEntitlement('ent_bad');
        } catch (MainlayerApiException $e) {
            $this->assertSame('not_found', $e->getResponseBody()['code']);
        }
    }

    // -------------------------------------------------------------------------
    // setHttpClient
    // -------------------------------------------------------------------------

    public function test_set_http_client_replaces_client(): void
    {
        $client = $this->makeClient([]);

        $mock = new MockHandler([
            $this->jsonResponse(['valid' => true, 'entitlement_id' => 'ent_new']),
        ]);

        $newHttp = new Client(['handler' => HandlerStack::create($mock)]);
        $client->setHttpClient($newHttp);

        $result = $client->checkEntitlement('tok_test');

        $this->assertSame('ent_new', $result['entitlement_id']);
    }
}
