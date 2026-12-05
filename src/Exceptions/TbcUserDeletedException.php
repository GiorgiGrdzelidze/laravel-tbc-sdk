<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Exceptions;

/**
 * USER_IS_DELETED: the linked user does not exist or is deleted.
 */
final class TbcUserDeletedException extends TbcUserStateException {}
