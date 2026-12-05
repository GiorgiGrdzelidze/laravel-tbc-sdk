<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Exceptions;

/**
 * GENERAL_ERROR, SystemError, ApplicationError or any other 5xx: the bank, or a gateway in
 * front of it, did not finish the request. Whether a transfer import was processed is then
 * unknown whatever the HTTP status, so import() throws TbcTransferOutcomeUnknownException with this as its cause.
 */
final class TbcGeneralErrorException extends TbcApiException {}
