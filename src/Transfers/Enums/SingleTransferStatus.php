<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Transfers\Enums;

/**
 * Documented statuses of a single transfer.
 */
enum SingleTransferStatus: string
{
    case InitialState = 'Initial state';
    case Draft = 'Draft';
    case Registered = 'Registered';
    case Deleted = 'Deleted';
    case WaitingForCertification = 'Waiting for certification';
    case InProgress = 'In progress';
    case Error = 'Error';
    case Finished = 'Finished';
    case Failed = 'Failed';
    case Cancelled = 'Cancelled';
}
