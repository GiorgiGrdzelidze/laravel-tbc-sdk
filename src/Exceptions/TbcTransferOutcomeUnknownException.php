<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Exceptions;

use Throwable;

/**
 * A transfer import reached TBC, or may have, but its answer is lost or says
 * nothing certain: a dropped connection or timeout, a 5xx or GENERAL_ERROR, a
 * redirect, a 408, 409 or 425, or a 2xx the SDK cannot read in full.
 *
 * The orders may exist. Look each one up with findId() and its external id before
 * sending it again; getPrevious() holds the cause.
 */
final class TbcTransferOutcomeUnknownException extends TbcSdkException
{
    /** Request Timeout, Conflict, Too Early: none says whether the order was created. */
    public const UNCERTAIN_STATUSES = [408, 409, 425];

    /**
     * @param  list<string>  $externalIds  The external ids sent with the request, to look the orders up by.
     */
    public function __construct(
        public readonly array $externalIds,
        Throwable $previous,
    ) {
        $lookup = $externalIds === []
            ? 'No external id was sent, so they can only be found in Business Internet Banking.'
            : 'Look them up with findId() ('.implode(', ', $externalIds).') before sending them again.';

        parent::__construct(
            'The outcome of the TBC transfer import is unknown and the orders may exist. '.$lookup.' Cause: '.$previous->getMessage(),
            0,
            $previous,
        );
    }

    /**
     * Whether an exception thrown by a transfer POST leaves its outcome unknown.
     *
     * Unknown: the request failed in transit, the answer cannot be read in full,
     * the bank did not finish (GENERAL_ERROR, SystemError, ApplicationError or a
     * 5xx, whatever the status), or the status says nothing certain (3xx, 408,
     * 409, 425). TBC's own duplicate answer is certain whatever its status.
     */
    public static function causedBy(Throwable $e): bool
    {
        if ($e instanceof TbcDuplicatedTransferException) {
            return false;
        }

        if ($e instanceof TbcConnectionException || $e instanceof TbcUnexpectedResponseException || $e instanceof TbcGeneralErrorException) {
            return true;
        }

        if ($e instanceof TbcHttpException) {
            return $e->status >= 500 || ($e->status >= 300 && $e->status < 400) || in_array($e->status, self::UNCERTAIN_STATUSES, true);
        }

        return false;
    }
}
