<?php

namespace Mainlayer\Laravel\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Local cache of Mainlayer entitlement records.
 *
 * @property int         $id
 * @property string      $token_hash
 * @property string|null $entitlement_id
 * @property string|null $resource
 * @property bool        $valid
 * @property Carbon|null $entitlement_expires_at
 * @property Carbon|null $cache_expires_at
 * @property array       $metadata
 * @property Carbon      $created_at
 * @property Carbon      $updated_at
 */
class Entitlement extends Model
{
    protected $table = 'mainlayer_entitlements';

    protected $fillable = [
        'token_hash',
        'entitlement_id',
        'resource',
        'valid',
        'entitlement_expires_at',
        'cache_expires_at',
        'metadata',
    ];

    protected $casts = [
        'valid' => 'boolean',
        'entitlement_expires_at' => 'datetime',
        'cache_expires_at' => 'datetime',
        'metadata' => 'array',
    ];

    // -------------------------------------------------------------------------
    // Scopes
    // -------------------------------------------------------------------------

    /**
     * Scope: only records whose cache has not yet expired.
     */
    public function scopeNotExpired(Builder $query): Builder
    {
        return $query->where('cache_expires_at', '>', now());
    }

    /**
     * Scope: match a specific resource (or null resource).
     */
    public function scopeForResource(Builder $query, ?string $resource): Builder
    {
        return $resource !== null
            ? $query->where('resource', $resource)
            : $query->whereNull('resource');
    }

    // -------------------------------------------------------------------------
    // Static helpers
    // -------------------------------------------------------------------------

    /**
     * Find a cached entitlement record for the given token and optional resource.
     *
     * @param  string  $token  The raw entitlement token.
     * @param  string|null  $resource  The optional resource identifier.
     * @return static|null
     */
    public static function findByToken(string $token, ?string $resource = null): ?static
    {
        $hash = static::hashToken($token, $resource);

        return static::query()
            ->where('token_hash', $hash)
            ->forResource($resource)
            ->first();
    }

    /**
     * Create or update a cached entitlement from an API response.
     *
     * @param  string  $token      The raw token.
     * @param  string|null  $resource  The resource identifier.
     * @param  array  $apiResponse  The API response from checkEntitlement().
     * @param  int  $ttl  Cache TTL in seconds.
     * @return static
     */
    public static function upsertFromApiResponse(
        string $token,
        ?string $resource,
        array $apiResponse,
        int $ttl
    ): static {
        $hash = static::hashToken($token, $resource);

        return static::updateOrCreate(
            ['token_hash' => $hash],
            [
                'entitlement_id' => $apiResponse['entitlement_id'] ?? null,
                'resource' => $resource,
                'valid' => (bool) ($apiResponse['valid'] ?? false),
                'entitlement_expires_at' => isset($apiResponse['expires_at'])
                    ? Carbon::parse($apiResponse['expires_at'])
                    : null,
                'cache_expires_at' => now()->addSeconds($ttl),
                'metadata' => $apiResponse['metadata'] ?? [],
            ]
        );
    }

    // -------------------------------------------------------------------------
    // Instance helpers
    // -------------------------------------------------------------------------

    /**
     * Determine whether this cached record has passed its cache expiry.
     */
    public function isExpired(): bool
    {
        if ($this->cache_expires_at === null) {
            return true;
        }

        return $this->cache_expires_at->isPast();
    }

    /**
     * Convert this model to the standard entitlement array expected by
     * the rest of the package.
     *
     * @return array{valid: bool, entitlement_id: string|null, expires_at: string|null, metadata: array}
     */
    public function toEntitlementArray(): array
    {
        return [
            'valid' => $this->valid,
            'entitlement_id' => $this->entitlement_id,
            'expires_at' => $this->entitlement_expires_at?->toIso8601String(),
            'metadata' => $this->metadata ?? [],
        ];
    }

    // -------------------------------------------------------------------------
    // Internal
    // -------------------------------------------------------------------------

    /**
     * Hash a token + resource pair for safe storage.
     */
    protected static function hashToken(string $token, ?string $resource): string
    {
        return hash('sha256', $token . '|' . ($resource ?? ''));
    }
}
