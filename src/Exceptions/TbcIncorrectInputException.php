<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Exceptions;

/**
 * INCORRECT_INPUT_DATA or a ValidationError: the request parameters are wrong.
 */
final class TbcIncorrectInputException extends TbcApiException {}
