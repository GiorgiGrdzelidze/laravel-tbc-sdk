<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Exceptions;

use Throwable;

/**
 * Thrown when the OAuth2 token request fails.
 *
 * The token endpoint answers errors as {error, error_description}.
 */
final class TbcAuthenticationException extends TbcSdkException
{
    public function __construct(
        string $message,
        public readonly ?int $status = null,
        public readonly ?string $error = null,
        public readonly ?string $errorDescription = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $status ?? 0, $previous);
    }
}
