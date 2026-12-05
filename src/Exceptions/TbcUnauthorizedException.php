<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Exceptions;

/**
 * Unauthorized (401): the access token is missing, invalid or expired, even after a fresh token.
 */
final class TbcUnauthorizedException extends TbcApiException {}
