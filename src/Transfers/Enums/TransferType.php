<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Transfers\Enums;

/**
 * Transfer order type (transferType).
 */
enum TransferType: string
{
    case ToOwnAccount = 'TransferToOwnAccount';
    case WithinBank = 'TransferWithinBank';
    case ToOtherBankNationalCurrency = 'TransferToOtherBankNationalCurrency';
    case ToOtherBankForeignCurrency = 'TransferToOtherBankForeignCurrency';
    case Treasury = 'TreasuryTransfer';
}
