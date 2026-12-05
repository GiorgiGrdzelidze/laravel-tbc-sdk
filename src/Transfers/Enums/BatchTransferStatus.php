<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Transfers\Enums;

/**
 * Documented statuses of a batch transfer.
 */
enum BatchTransferStatus: string
{
    case Uploading = 'Uploading';
    case Registered = 'Registered';
    case WaitingForCertification = 'Waiting for certification';
    case InProgress = 'In progress';
    case Finished = 'Finished';
    case FinishedWithErrors = 'Finished with errors';
    case Failed = 'Failed';
    case Cancelled = 'Cancelled';
    case Error = 'Error';
}
