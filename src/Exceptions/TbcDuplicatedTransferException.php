<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Exceptions;

/**
 * DUPLICATED_SINGLE_TRANSFER_REQUEST: a transfer with the same external id was already received.
 */
final class TbcDuplicatedTransferException extends TbcApiException {}
