<?php

namespace Mainlayer\Laravel\Facades;

use Illuminate\Support\Facades\Facade;
use Mainlayer\Laravel\MainlayerClient;

/**
 * @method static array checkEntitlement(string $token, ?string $resource = null)
 * @method static array getEntitlement(string $entitlementId)
 * @method static array listEntitlements(array $filters = [])
 * @method static array revokeEntitlement(string $entitlementId)
 * @method static array createPaymentSession(array $data)
 * @method static array getUsage(array $filters = [])
 * @method static array get(string $path, array $query = [])
 * @method static array post(string $path, array $data = [])
 * @method static array delete(string $path)
 *
 * @see \Mainlayer\Laravel\MainlayerClient
 */
class Mainlayer extends Facade
{
    /**
     * Get the registered name of the component in the IoC container.
     */
    protected static function getFacadeAccessor(): string
    {
        return MainlayerClient::class;
    }
}
