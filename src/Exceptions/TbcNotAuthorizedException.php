<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Exceptions;

/**
 * NOT_AUTHORIZED (403): the linked user lacks the permission in Business Internet Banking, or the token lacks the scope.
 */
final class TbcNotAuthorizedException extends TbcApiException {}
