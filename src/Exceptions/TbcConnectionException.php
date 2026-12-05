<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Exceptions;

use Throwable;

/**
 * Thrown when a request could not be sent or its answer could not be read in
 * full: no connection, a timeout, a connection cut while the answer arrived, or
 * anything else the HTTP layer threw.
 *
 * The HTTP layer's own exception is not kept, because it carries the request
 * with its Authorization header; its class and message are.
 *
 * A transfer import that fails this way is rethrown as
 * TbcTransferOutcomeUnknownException, since the order may have been created.
 */
final class TbcConnectionException extends TbcSdkException
{
    /**
     * @param  class-string|string|null  $causeClass  Class of the exception the HTTP layer threw.
     */
    public function __construct(
        public readonly string $method,
        public readonly string $url,
        public readonly ?string $causeClass = null,
        public readonly ?string $causeMessage = null,
    ) {
        $message = "The request to TBC failed before a full answer was read: {$method} {$url}";
        if ($causeClass !== null) {
            $message .= " ({$causeClass}".($causeMessage !== null && $causeMessage !== '' ? ": {$causeMessage}" : '').')';
        }

        parent::__construct($message);
    }

    /**
     * @param  list<string>  $secrets  Values replaced in the cause's message.
     *
     * @internal
     */
    public static function causedBy(string $method, string $url, #[\SensitiveParameter] Throwable $cause, #[\SensitiveParameter] array $secrets = []): self
    {
        $message = $cause->getMessage();
        foreach ($secrets as $secret) {
            if ($secret !== '') {
                $message = str_replace($secret, '[redacted]', $message);
            }
        }

        return new self($method, $url, $cause::class, $message);
    }
}
