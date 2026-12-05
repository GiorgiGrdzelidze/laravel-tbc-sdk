<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Accounts\Enums;

/**
 * Movement transaction type (transactionType).
 */
enum TransactionType: int
{
    case OwnAccountsTransfer = 1;
    case CurrencyExchange = 5;
    case Income = 20;
    case OutgoingTransferOrCashWithdrawal = 30;
    case UtilityOrSimilarPayment = 31;
    case BudgetTransfer = 32;
    case OtherExpense = 33;
}
