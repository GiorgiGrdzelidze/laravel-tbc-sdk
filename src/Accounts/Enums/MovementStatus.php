<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Accounts\Enums;

/**
 * Authorization status of a movement (statusCode).
 *
 * The REST codes differ from the old SOAP service, where 3 meant authorized.
 */
enum MovementStatus: int
{
    case Authorized = 0;
    case WaitingForSecondAuthorization = 1;
    case WaitingForAuthorization = 2;
}
