<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Transfers\Enums;

/**
 * Who pays the fees of a foreign currency transfer to another bank.
 */
enum ChargeDetails: string
{
    // Shared: the beneficiary receives the amount less the intermediary bank's fee.
    case Sha = 'SHA';
    // The sender pays all charges.
    case Our = 'OUR';
}
