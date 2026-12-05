<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Auth\Dto;

use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcConfigurationException;
use GiorgiGrdzelidze\TbcSdk\Support\Value;
use WeakMap;

/**
 * OAuth2 token response of POST /oauth/token.
 *
 * The token itself is read with token(). It is not a property, so dumps, array
 * casts, json_encode() and toArray() never show it, and the object refuses to be
 * serialized or cloned.
 */
final class AccessToken
{
    /** @var WeakMap<self, string>|null */
    private static ?WeakMap $tokens = null;

    public function __construct(
        #[\SensitiveParameter] string $accessToken,
        public readonly int $expiresIn,
        public readonly string $tokenType = 'Bearer',
        public readonly ?string $scope = null,
        public readonly ?int $issuedAt = null,
    ) {
        self::tokens()[$this] = $accessToken;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(#[\SensitiveParameter] array $data): self
    {
        return new self(
            accessToken: Value::string($data['access_token'] ?? null) ?? '',
            expiresIn: Value::int($data['expires_in'] ?? null) ?? 0,
            tokenType: Value::string($data['token_type'] ?? null) ?? 'Bearer',
            scope: Value::string($data['scope'] ?? null),
            issuedAt: Value::int($data['issued_at'] ?? null),
        );
    }

    /**
     * The access token, to send as "Authorization: Bearer ...".
     */
    public function token(): string
    {
        return self::tokens()[$this] ?? '';
    }

    /**
     * Scopes granted to this token.
     *
     * @return list<string>
     */
    public function scopes(): array
    {
        return $this->scope === null ? [] : array_values(array_filter(explode(' ', $this->scope)));
    }

    /**
     * The response without the token itself.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'token_type' => $this->tokenType,
            'scope' => $this->scope,
            'issued_at' => $this->issuedAt,
            'expires_in' => $this->expiresIn,
        ];
    }

    /**
     * @return array<string, mixed>
     *
     * @throws TbcConfigurationException
     */
    public function __serialize(): array
    {
        throw new TbcConfigurationException('A TBC access token cannot be serialized.');
    }

    private function __clone() {}

    /**
     * @return WeakMap<self, string>
     */
    private static function tokens(): WeakMap
    {
        return self::$tokens ??= new WeakMap;
    }
}
