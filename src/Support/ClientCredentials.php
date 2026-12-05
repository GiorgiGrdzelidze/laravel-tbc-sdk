<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Support;

use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcConfigurationException;
use WeakMap;

/**
 * Client ID and Secret of the API integration.
 *
 * The secret is not a property of the object, so dumps, array casts, var_export()
 * and json_encode() never show it, and the object refuses to be serialized or cloned.
 */
final class ClientCredentials
{
    /** @var WeakMap<self, string|null>|null */
    private static ?WeakMap $secrets = null;

    public function __construct(
        public readonly ?string $clientId,
        #[\SensitiveParameter] ?string $clientSecret,
    ) {
        self::secrets()[$this] = $clientSecret;
    }

    /**
     * @param  array<mixed>  $config  The tbc-sdk config array.
     */
    public static function fromArray(#[\SensitiveParameter] array $config): self
    {
        return new self(self::nullable($config['client_id'] ?? null), self::nullable($config['client_secret'] ?? null));
    }

    public function hasSecret(): bool
    {
        return $this->secret() !== null;
    }

    /**
     * @internal Read by the token manager only.
     */
    public function secret(): ?string
    {
        return self::secrets()[$this] ?? null;
    }

    /**
     * @return array<string, string|null>
     */
    public function __debugInfo(): array
    {
        return ['clientId' => $this->clientId, 'clientSecret' => $this->hasSecret() ? '[redacted]' : null];
    }

    /**
     * @return array<string, mixed>
     *
     * @throws TbcConfigurationException
     */
    public function __serialize(): array
    {
        throw new TbcConfigurationException('The TBC client credentials cannot be serialized.');
    }

    private function __clone() {}

    /**
     * @return WeakMap<self, string|null>
     */
    private static function secrets(): WeakMap
    {
        return self::$secrets ??= new WeakMap;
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
