<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Exceptions;

use Throwable;

/**
 * Thrown when TBC answers with an HTTP error that carries no problem details.
 */
class TbcHttpException extends TbcSdkException
{
    public function __construct(
        public readonly int $status,
        public readonly ?string $body = null,
        public readonly ?string $url = null,
        ?string $message = null,
        ?Throwable $previous = null,
    ) {
        $message ??= "TBC HTTP error {$status}".($url !== null ? " for {$url}" : '');

        parent::__construct($message, $status, $previous);
    }
}
