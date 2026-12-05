<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Exceptions;

/**
 * ObjectNotFound (404): the requested movement, transfer or batch does not exist.
 */
class TbcNotFoundException extends TbcApiException {}
