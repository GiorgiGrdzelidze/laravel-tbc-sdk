<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Exceptions;

/**
 * VALIDATION_ERROR: a transfer failed the bank's business validation.
 */
final class TbcBusinessValidationException extends TbcApiException {}
