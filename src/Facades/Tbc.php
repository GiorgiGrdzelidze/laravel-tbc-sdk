<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Facades;

use GiorgiGrdzelidze\TbcSdk\TbcClient;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \GiorgiGrdzelidze\TbcSdk\Accounts\AccountsClient accounts()
 * @method static \GiorgiGrdzelidze\TbcSdk\Transfers\TransfersClient transfers()
 * @method static \GiorgiGrdzelidze\TbcSdk\Support\TbcConfig config()
 *
 * Accounts (account, currency, period, then paging, in that order everywhere):
 * - Tbc::accounts()->movements()->page($account, $currency, $from, $to, $pageIndex, $pageSize, $lastMovementTimestamp)
 * - Tbc::accounts()->movements()->stream($account, $currency, $from, $to, $pageSize, $lastMovementTimestamp)
 * - Tbc::accounts()->movements()->find($movementId)
 * - Tbc::accounts()->statement()->get($account, $currency, $from, $to)
 * - Tbc::accounts()->balance()->get($iban, $currency)
 *
 * Transfers:
 * - Tbc::transfers()->single()->import($orders)
 * - Tbc::transfers()->single()->status($transferId)
 * - Tbc::transfers()->single()->findId($transferExternalId)
 * - Tbc::transfers()->batch()->import($batch)
 * - Tbc::transfers()->batch()->status($batchTransferId)
 * - Tbc::transfers()->batch()->findId($batchTransferExternalId)
 *
 * @see TbcClient
 */
final class Tbc extends Facade
{
    /**
     * {@inheritdoc}
     */
    protected static function getFacadeAccessor(): string
    {
        return 'tbc';
    }
}
