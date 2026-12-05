<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Exceptions;

/**
 * HTTP 429: too many requests. Nothing was processed; send the request again later.
 */
final class TbcTooManyRequestsException extends TbcApiException
{
    /** Seconds from the Retry-After header, when TBC sent one. */
    public ?int $retryAfter = null;
}
