<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Exceptions;

use GiorgiGrdzelidze\TbcSdk\Support\Json;
use GiorgiGrdzelidze\TbcSdk\Support\ProblemDetails;
use Illuminate\Http\Client\Response;

/**
 * Maps a response that is not a 2xx to the matching typed exception.
 */
final class TbcExceptionFactory
{
    /** @var array<string, class-string<TbcApiException>> */
    private const BY_TITLE = [
        'INCORRECT_INPUT_DATA' => TbcIncorrectInputException::class,
        'INVALID_ACCOUNT' => TbcInvalidAccountException::class,
        'USER_IS_DELETED' => TbcUserDeletedException::class,
        'USER_IS_NOT_ACTIVE' => TbcUserNotActiveException::class,
        'USER_IS_BLOCKED' => TbcUserBlockedException::class,
        'NOT_AUTHORIZED' => TbcNotAuthorizedException::class,
        'MOVEMENT_NOT_FOUND' => TbcMovementNotFoundException::class,
        'GENERAL_ERROR' => TbcGeneralErrorException::class,
    ];

    /** @var array<string, class-string<TbcApiException>> */
    private const BY_CODE = [
        'ValidationError' => TbcIncorrectInputException::class,
        'VALIDATION_ERROR' => TbcBusinessValidationException::class,
        'DUPLICATED_SINGLE_TRANSFER_REQUEST' => TbcDuplicatedTransferException::class,
        'DomainError' => TbcDomainException::class,
        'ForbiddenError' => TbcNotAuthorizedException::class,
        'Unauthorized' => TbcUnauthorizedException::class,
        'ObjectNotFound' => TbcNotFoundException::class,
        'SystemError' => TbcGeneralErrorException::class,
        'ApplicationError' => TbcGeneralErrorException::class,
    ];

    /** @var array<int, class-string<TbcApiException>> */
    private const BY_STATUS = [
        401 => TbcUnauthorizedException::class,
        403 => TbcNotAuthorizedException::class,
        404 => TbcNotFoundException::class,
        429 => TbcTooManyRequestsException::class,
    ];

    public static function fromResponse(#[\SensitiveParameter] Response $response, string $url): TbcHttpException
    {
        $status = $response->status();
        $body = $response->body();
        $json = Json::decodeObject($body);
        $isProblem = $json !== null && ProblemDetails::matches($json);

        $problem = $isProblem ? ProblemDetails::fromArray($json) : new ProblemDetails(status: $status, raw: $json ?? []);
        $class = self::resolve($problem, $status);

        if ($class === null) {
            return $isProblem ? new TbcApiException($problem, $status, $body, $url) : new TbcHttpException($status, $body, $url);
        }

        $exception = new $class($problem, $status, $body, $url);

        if ($exception instanceof TbcTooManyRequestsException) {
            $retryAfter = trim($response->header('Retry-After'));
            $exception->retryAfter = ctype_digit($retryAfter) ? (int) $retryAfter : null;
        }

        return $exception;
    }

    /**
     * @return class-string<TbcApiException>|null
     */
    private static function resolve(ProblemDetails $problem, int $status): ?string
    {
        if ($problem->title !== null && isset(self::BY_TITLE[$problem->title])) {
            return self::BY_TITLE[$problem->title];
        }

        $code = $problem->code ?? self::typeFragment($problem->type);
        if ($code !== null && isset(self::BY_CODE[$code])) {
            return self::BY_CODE[$code];
        }

        if (isset(self::BY_STATUS[$status])) {
            return self::BY_STATUS[$status];
        }

        return $status >= 500 ? TbcGeneralErrorException::class : null;
    }

    // "/error-codes#ValidationError" carries the code after the "#".
    private static function typeFragment(?string $type): ?string
    {
        if ($type === null || ! str_contains($type, '#')) {
            return null;
        }

        $fragment = substr($type, strrpos($type, '#') + 1);

        return $fragment === '' ? null : $fragment;
    }
}
