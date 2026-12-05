<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Exceptions;

use GiorgiGrdzelidze\TbcSdk\Support\ProblemDetails;

/**
 * Thrown when TBC answers with an application/problem+json error, or with a
 * status that has its own subclass (401, 403, 404, 429, 5xx) whatever the body.
 *
 * Subclasses name the documented errors; this class is used for any other problem.
 */
class TbcApiException extends TbcHttpException
{
    public function __construct(
        public readonly ProblemDetails $problem,
        int $status,
        ?string $body = null,
        ?string $url = null,
    ) {
        $message = 'TBC error '.$status;
        $label = $problem->title ?? $problem->code;
        if ($label !== null && $label !== '') {
            $message .= ' '.$label;
        }
        if ($problem->detail !== null && $problem->detail !== '' && $problem->detail !== $label) {
            $message .= ': '.$problem->detail;
        }
        if ($problem->traceId !== null && $problem->traceId !== '') {
            $message .= ' (traceId '.$problem->traceId.')';
        }
        if ($message === 'TBC error '.$status && $url !== null) {
            $message .= ' for '.$url;
        }

        parent::__construct($status, $body, $url, $message);
    }

    /**
     * The problem title, e.g. INVALID_ACCOUNT.
     */
    public function title(): ?string
    {
        return $this->problem->title;
    }

    /**
     * The problem code, e.g. DomainError.
     */
    public function errorCode(): ?string
    {
        return $this->problem->code;
    }

    /**
     * The trace id to quote to TBC support.
     */
    public function traceId(): ?string
    {
        return $this->problem->traceId;
    }

    /**
     * Field-level validation messages.
     *
     * @return array<string, list<string>>
     */
    public function errors(): array
    {
        return $this->problem->errors;
    }
}
