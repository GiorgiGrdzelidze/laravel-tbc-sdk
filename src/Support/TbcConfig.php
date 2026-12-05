<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Support;

use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcConfigurationException;

/**
 * Validated view of config/tbc-sdk.php, without the client secret.
 */
final readonly class TbcConfig
{
    public const PRODUCTION_URL = 'https://api.tbcbank.ge';

    public const TEST_URL = 'https://test-api.tbcbank.ge';

    /**
     * @param  array<string, string>  $scopes
     * @param  int  $timeout  Seconds a request may take, at least 1.
     * @param  int  $connectTimeout  Seconds to wait for the connection, at least 1.
     * @param  int  $retryTimes  Attempts for a GET on a connection failure or a 502, 503 or 504, at least 1.
     * @param  int  $retrySleepMs  Milliseconds between those attempts.
     * @param  int  $safetyTtl  A token is renewed this many seconds before it expires.
     */
    public function __construct(
        public string $environment,
        public string $baseUrl,
        public string $tokenUrl,
        public ?string $clientId,
        public array $scopes,
        public int $timeout = 30,
        public int $connectTimeout = 10,
        public int $retryTimes = 2,
        public int $retrySleepMs = 250,
        public ?string $cacheStore = null,
        public string $cacheKeyPrefix = 'tbc-sdk:token:',
        public int $safetyTtl = 60,
    ) {}

    /**
     * @param  array<mixed>  $config
     *
     * @throws TbcConfigurationException
     */
    public static function fromArray(#[\SensitiveParameter] array $config): self
    {
        $environment = strtolower(trim(self::nullable($config['environment'] ?? null) ?? 'production'));
        $environment = match ($environment) {
            'production', 'prod', 'live' => 'production',
            'test', 'sandbox' => 'test',
            default => throw new TbcConfigurationException(
                "Unknown TBC environment '{$environment}'. Use 'production' or 'test'."
            ),
        };

        $baseUrl = self::url(
            $config['base_url'] ?? null,
            $environment === 'test' ? self::TEST_URL : self::PRODUCTION_URL,
            'base_url',
        );
        $tokenUrl = self::url($config['token_url'] ?? null, $baseUrl.'/oauth/token', 'token_url');

        $scopes = [];
        foreach ((array) ($config['scopes'] ?? []) as $domain => $scope) {
            $scope = is_scalar($scope) ? trim((string) $scope) : '';
            if ($scope === '') {
                throw new TbcConfigurationException("The scope for '{$domain}' is empty.");
            }
            $scopes[(string) $domain] = $scope;
        }
        $scopes += ['accounts' => 'bab_accounts', 'transfers' => 'bab_transfers'];

        $http = (array) ($config['http'] ?? []);
        $cache = (array) ($config['token_cache'] ?? []);

        return new self(
            environment: $environment,
            baseUrl: $baseUrl,
            tokenUrl: $tokenUrl,
            clientId: self::nullable($config['client_id'] ?? null),
            scopes: $scopes,
            timeout: self::integer($http, 'timeout', 30, 1, 'http.'),
            connectTimeout: self::integer($http, 'connect_timeout', 10, 1, 'http.'),
            retryTimes: self::integer($http, 'retry_times', 2, 1, 'http.'),
            retrySleepMs: self::integer($http, 'retry_sleep_ms', 250, 0, 'http.'),
            cacheStore: self::nullable($cache['store'] ?? null),
            cacheKeyPrefix: self::nullable($cache['key_prefix'] ?? null) ?? 'tbc-sdk:token:',
            safetyTtl: self::integer($cache, 'safety_ttl', 60, 0, 'token_cache.'),
        );
    }

    /**
     * The OAuth2 scope for a part of the API ('accounts' or 'transfers').
     *
     * @throws TbcConfigurationException
     */
    public function scope(string $domain): string
    {
        return $this->scopes[$domain]
            ?? throw new TbcConfigurationException("No scope configured for '{$domain}'.");
    }

    /**
     * @param  array<mixed>  $values
     *
     * @throws TbcConfigurationException
     */
    private static function integer(array $values, string $key, int $default, int $min, string $prefix): int
    {
        $value = $values[$key] ?? null;
        if ($value === null || $value === '') {
            return $default;
        }

        $int = is_int($value) ? $value : (is_string($value) ? filter_var(trim($value), FILTER_VALIDATE_INT) : false);
        if ($int === false || $int < $min) {
            throw new TbcConfigurationException("tbc-sdk.{$prefix}{$key} must be a whole number of at least {$min}.");
        }

        return $int;
    }

    /**
     * @throws TbcConfigurationException
     */
    private static function url(mixed $value, string $default, string $key): string
    {
        $url = self::nullable($value) ?? $default;
        $url = rtrim($url, '/');

        if (filter_var($url, FILTER_VALIDATE_URL) === false || ! str_starts_with(strtolower($url), 'https://')) {
            throw new TbcConfigurationException("tbc-sdk.{$key} must be an https URL, got '{$url}'.");
        }

        return $url;
    }

    private static function nullable(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
