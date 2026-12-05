<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Auth;

use Closure;
use GiorgiGrdzelidze\TbcSdk\Auth\Dto\AccessToken;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcAuthenticationException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcConfigurationException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcConnectionException;
use GiorgiGrdzelidze\TbcSdk\Http\Transport;
use GiorgiGrdzelidze\TbcSdk\Support\ClientCredentials;
use GiorgiGrdzelidze\TbcSdk\Support\Json;
use GiorgiGrdzelidze\TbcSdk\Support\TbcConfig;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Throwable;
use WeakMap;

/**
 * Issues and caches OAuth2 client-credentials tokens, one per API part (scope).
 *
 * A token is kept in memory and in the Laravel cache until safety_ttl seconds
 * before it expires. The cache key includes the token URL, the client id and the
 * scope, so test and production tokens never mix.
 *
 * The tokens held in memory and the cache store are kept out of the object's
 * properties, so a dump of the manager shows neither.
 */
final class TokenManager
{
    /** @var WeakMap<self, array<string, array{token: string, expires_at: int}>>|null */
    private static ?WeakMap $held = null;

    /** @var WeakMap<self, CacheRepository|Closure(): CacheRepository>|null */
    private static ?WeakMap $caches = null;

    private readonly Transport $transport;

    /**
     * @param  CacheRepository|Closure(): CacheRepository  $cache  A closure is called on first use, so a wrong store fails there.
     */
    public function __construct(
        CacheRepository|Closure $cache,
        Factory $http,
        private readonly TbcConfig $config,
        private readonly ClientCredentials $credentials,
    ) {
        $this->transport = new Transport($http, $config);
        self::caches()[$this] = $cache;
        self::held()[$this] = [];
    }

    /**
     * A valid access token for 'accounts' or 'transfers'.
     *
     * @phpstan-impure
     *
     * @throws TbcAuthenticationException
     * @throws TbcConfigurationException
     */
    public function for(string $domain): string
    {
        $cached = $this->cached($domain);
        if ($cached !== null) {
            return $cached;
        }

        $token = $this->fetch($domain);
        $ttl = $token->expiresIn - $this->config->safetyTtl;
        $value = $token->token();

        if ($ttl > 0) {
            $key = $this->key($domain);
            $this->withCache(static fn (CacheRepository $cache): bool => $cache->put($key, $value, $ttl), $value);
            $this->hold($domain, ['token' => $value, 'expires_at' => Carbon::now()->getTimestamp() + $ttl]);
        }

        return $value;
    }

    /**
     * Whether a still valid token is held for the domain.
     *
     * @phpstan-impure
     *
     * @throws TbcConfigurationException
     */
    public function has(string $domain): bool
    {
        return $this->cached($domain) !== null;
    }

    /**
     * Drop the held token so the next call asks for a new one.
     *
     * @throws TbcConfigurationException
     */
    public function forget(string $domain): void
    {
        $this->hold($domain, null);
        $key = $this->key($domain);
        $this->withCache(static fn (CacheRepository $cache): bool => $cache->forget($key));
    }

    /**
     * Request a new token from the token endpoint, bypassing the cache.
     *
     * A request that fails to go through is tried once more; asking for a token changes nothing at the bank.
     *
     * @throws TbcAuthenticationException
     * @throws TbcConfigurationException
     */
    public function fetch(string $domain): AccessToken
    {
        $clientId = $this->credentials->clientId;
        $clientSecret = $this->credentials->secret();

        if ($clientId === null || $clientSecret === null) {
            throw new TbcConfigurationException('TBC client_id and client_secret are not set. Check TBC_CLIENT_ID and TBC_CLIENT_SECRET.');
        }

        $scope = $this->config->scope($domain);

        $tokenUrl = $this->config->tokenUrl;

        try {
            $response = $this->transport->send(
                'POST',
                $tokenUrl,
                static fn (PendingRequest $request): Response => $request
                    ->withBasicAuth($clientId, $clientSecret)
                    ->asForm()
                    ->post($tokenUrl, ['grant_type' => 'client_credentials', 'scope' => $scope]),
                attempts: 2,
                secrets: [$clientSecret, base64_encode($clientId.':'.$clientSecret)],
            );
        } catch (TbcConnectionException $e) {
            throw new TbcAuthenticationException("Could not reach the TBC token endpoint for scope '{$scope}': {$e->getMessage()}", previous: $e);
        }

        $data = Json::decodeObject($response->body()) ?? [];

        if (! $response->successful()) {
            $error = isset($data['error']) && is_scalar($data['error']) ? (string) $data['error'] : null;
            $description = isset($data['error_description']) && is_scalar($data['error_description']) ? (string) $data['error_description'] : null;

            $message = "TBC token request for scope '{$scope}' failed: HTTP {$response->status()}";
            if ($error !== null) {
                $message .= " {$error}".($description !== null ? " ({$description})" : '');
            }

            throw new TbcAuthenticationException($message, $response->status(), $error, $description);
        }

        if (! isset($data['access_token']) || ! is_string($data['access_token']) || $data['access_token'] === '') {
            throw new TbcAuthenticationException("TBC token response for scope '{$scope}' did not contain access_token.", $response->status());
        }

        /** @var array<string, mixed> $data */
        return AccessToken::fromArray($data);
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['domains' => array_keys(self::held()[$this] ?? []), 'tokenUrl' => $this->config->tokenUrl];
    }

    /**
     * @throws TbcConfigurationException
     */
    private function cached(string $domain): ?string
    {
        $entry = (self::held()[$this] ?? [])[$domain] ?? null;
        if ($entry !== null) {
            if ($entry['expires_at'] > Carbon::now()->getTimestamp()) {
                return $entry['token'];
            }
            $this->hold($domain, null);
        }

        $key = $this->key($domain);
        $token = $this->withCache(static fn (CacheRepository $cache): mixed => $cache->get($key));

        return is_string($token) && $token !== '' ? $token : null;
    }

    /**
     * @param  array{token: string, expires_at: int}|null  $entry
     */
    private function hold(string $domain, #[\SensitiveParameter] ?array $entry): void
    {
        $held = self::held()[$this] ?? [];
        if ($entry === null) {
            unset($held[$domain]);
        } else {
            $held[$domain] = $entry;
        }

        self::held()[$this] = $held;
    }

    /**
     * Run one cache operation; a store that cannot be resolved or fails is a configuration
     * error. The store's own exception is not kept: its trace can hold the token.
     *
     * @template T
     *
     * @param  Closure(CacheRepository): T  $use
     * @return T
     *
     * @throws TbcConfigurationException
     */
    private function withCache(#[\SensitiveParameter] Closure $use, #[\SensitiveParameter] string $secret = ''): mixed
    {
        try {
            $cache = self::caches()[$this] ?? throw new TbcConfigurationException('This token manager has no cache store.');
            if ($cache instanceof Closure) {
                $cache = $cache();
                self::caches()[$this] = $cache;
            }

            return $use($cache);
        } catch (TbcConfigurationException $e) {
            throw $e;
        } catch (Throwable $e) {
            $reason = $secret === '' ? $e->getMessage() : str_replace($secret, '[redacted]', $e->getMessage());

            throw new TbcConfigurationException(
                'The token cache store '.($this->config->cacheStore === null ? '' : "'{$this->config->cacheStore}' ")."cannot be used: {$reason} Check TBC_TOKEN_CACHE_STORE.",
            );
        }
    }

    private function __clone() {}

    /**
     * @return WeakMap<self, array<string, array{token: string, expires_at: int}>>
     */
    private static function held(): WeakMap
    {
        return self::$held ??= new WeakMap;
    }

    /**
     * @return WeakMap<self, CacheRepository|Closure(): CacheRepository>
     */
    private static function caches(): WeakMap
    {
        return self::$caches ??= new WeakMap;
    }

    private function key(string $domain): string
    {
        $scope = $this->config->scopes[$domain] ?? $domain;

        return $this->config->cacheKeyPrefix.$domain.':'.sha1($this->config->tokenUrl.'|'.$this->credentials->clientId.'|'.$scope);
    }
}
