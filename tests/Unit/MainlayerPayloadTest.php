<?php

namespace Mainlayer\Laravel\Tests\Unit;

use Mainlayer\Laravel\Exceptions\MainlayerApiException;
use Mainlayer\Laravel\Facades\Mainlayer;
use Mainlayer\Laravel\MainlayerClient;
use Mockery;
use Mockery\MockInterface;
use Orchestra\Testbench\TestCase;

class MainlayerPayloadTest extends TestCase
{
    protected MockInterface $client;

    protected function getPackageProviders($app)
    {
        return ['Mainlayer\Laravel\MainlayerServiceProvider'];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = Mockery::mock(MainlayerClient::class);
        $this->app->instance(MainlayerClient::class, $this->client);
    }

    /** @test */
    public function checkEntitlementReturnsValidResponse(): void
    {
        $this->client
            ->shouldReceive('checkEntitlement')
            ->with('token_123', 'res_api')
            ->once()
            ->andReturn([
                'valid' => true,
                'entitlement_id' => 'ent_abc123',
                'expires_at' => '2025-12-31T23:59:59Z',
                'metadata' => ['tier' => 'premium'],
            ]);

        $result = Mainlayer::checkEntitlement('token_123', 'res_api');

        $this->assertTrue($result['valid']);
        $this->assertEquals('ent_abc123', $result['entitlement_id']);
        $this->assertIsString($result['expires_at']);
        $this->assertIsArray($result['metadata']);
    }

    /** @test */
    public function getEntitlementReturnsDetails(): void
    {
        $this->client
            ->shouldReceive('getEntitlement')
            ->with('ent_abc123')
            ->once()
            ->andReturn([
                'id' => 'ent_abc123',
                'resource_id' => 'res_api',
                'status' => 'active',
                'expires_at' => '2025-12-31T23:59:59Z',
            ]);

        $result = Mainlayer::getEntitlement('ent_abc123');

        $this->assertEquals('ent_abc123', $result['id']);
        $this->assertEquals('active', $result['status']);
    }

    /** @test */
    public function listEntitlementsFilters(): void
    {
        $this->client
            ->shouldReceive('listEntitlements')
            ->with(['status' => 'active', 'resource' => 'res_api'])
            ->once()
            ->andReturn([
                'data' => [
                    ['id' => 'ent_1', 'status' => 'active'],
                    ['id' => 'ent_2', 'status' => 'active'],
                ],
                'pagination' => ['total' => 2],
            ]);

        $result = Mainlayer::listEntitlements(['status' => 'active', 'resource' => 'res_api']);

        $this->assertIsArray($result['data']);
        $this->assertCount(2, $result['data']);
    }

    /** @test */
    public function createPaymentSessionReturnsUrl(): void
    {
        $this->client
            ->shouldReceive('createPaymentSession')
            ->with([
                'resource' => 'res_api',
                'amount' => 9900,
                'currency' => 'USD',
            ])
            ->once()
            ->andReturn([
                'session_id' => 'sess_abc123',
                'payment_url' => 'https://pay.mainlayer.fr/sess_abc123',
                'expires_at' => '2025-12-01T00:00:00Z',
            ]);

        $result = Mainlayer::createPaymentSession([
            'resource' => 'res_api',
            'amount' => 9900,
            'currency' => 'USD',
        ]);

        $this->assertEquals('sess_abc123', $result['session_id']);
        $this->assertStringContainsString('https://pay.mainlayer.fr/', $result['payment_url']);
    }

    /** @test */
    public function getUsageReturnsMetrics(): void
    {
        $this->client
            ->shouldReceive('getUsage')
            ->with(['from' => '2025-01-01', 'to' => '2025-01-31'])
            ->once()
            ->andReturn([
                'total_requests' => 1500,
                'paid_requests' => 1200,
                'free_requests' => 300,
                'revenue' => 12000,
            ]);

        $result = Mainlayer::getUsage(['from' => '2025-01-01', 'to' => '2025-01-31']);

        $this->assertEquals(1500, $result['total_requests']);
        $this->assertEquals(1200, $result['paid_requests']);
    }

    /** @test */
    public function genericGetRequestWorks(): void
    {
        $this->client
            ->shouldReceive('get')
            ->with('/v1/entitlements/ent_123', [])
            ->once()
            ->andReturn(['id' => 'ent_123', 'status' => 'active']);

        $result = Mainlayer::get('/v1/entitlements/ent_123');

        $this->assertEquals('ent_123', $result['id']);
    }

    /** @test */
    public function genericPostRequestWorks(): void
    {
        $this->client
            ->shouldReceive('post')
            ->with('/v1/sessions', ['resource' => 'res_api'])
            ->once()
            ->andReturn(['session_id' => 'sess_123']);

        $result = Mainlayer::post('/v1/sessions', ['resource' => 'res_api']);

        $this->assertEquals('sess_123', $result['session_id']);
    }

    /** @test */
    public function genericDeleteRequestWorks(): void
    {
        $this->client
            ->shouldReceive('delete')
            ->with('/v1/entitlements/ent_123')
            ->once()
            ->andReturn(['success' => true]);

        $result = Mainlayer::delete('/v1/entitlements/ent_123');

        $this->assertTrue($result['success']);
    }

    /** @test */
    public function middlewareHandlesValidToken(): void
    {
        $this->client
            ->shouldReceive('checkEntitlement')
            ->with('valid_token', null)
            ->once()
            ->andReturn(['valid' => true]);

        $response = $this->get('/api/protected', [
            'X-Mainlayer-Entitlement' => 'valid_token',
        ]);

        $this->assertEquals(200, $response->getStatusCode());
    }

    /** @test */
    public function middlewareRejects402OnInvalidToken(): void
    {
        $this->client
            ->shouldReceive('checkEntitlement')
            ->with('invalid_token', null)
            ->once()
            ->andReturn(['valid' => false]);

        $response = $this->get('/api/protected', [
            'X-Mainlayer-Entitlement' => 'invalid_token',
        ]);

        $this->assertEquals(402, $response->getStatusCode());
    }

    /** @test */
    public function clientRetryableError(): void
    {
        $this->client
            ->shouldReceive('checkEntitlement')
            ->times(2)
            ->andThrow(new MainlayerApiException('Service temporarily unavailable', 503, []));

        $this->expectException(MainlayerApiException::class);
        Mainlayer::checkEntitlement('token', 'res');
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}
