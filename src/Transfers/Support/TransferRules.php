<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Transfers\Support;

use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\AccountIdentification;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\BatchTransferOrder;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\Money;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\SingleTransferOrder;
use GiorgiGrdzelidze\TbcSdk\Transfers\Enums\TransferType;

/**
 * The transfer rules TBC documents, plus the SDK's own for amounts and external
 * ids, checked before anything is sent.
 *
 * Rules on which the TBC pages contradict each other are left to the bank.
 *
 * @internal
 */
final class TransferRules
{
    public const MAX_SINGLE_ORDERS = 10;

    public const MAX_BATCH_ORDERS = 1000;

    public const MAX_DESCRIPTION = 140;

    public const MAX_ADDITIONAL_DESCRIPTION = 210;

    /** Up to 13 integer digits and 2 decimals, no leading zeros, no sign or exponent. */
    public const AMOUNT = '/^(?:0|[1-9]\d{0,12})(?:\.\d{1,2})?\z/';

    /** 1 to 64 letters, digits, ".", "_" or "-", starting with a letter or digit: safe in a URL path as it is. */
    public const EXTERNAL_ID = '/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}\z/';

    /**
     * @return list<string>
     */
    public static function account(AccountIdentification $account, string $path): array
    {
        $errors = self::text(['accountNumber' => $account->accountNumber, 'accountCurrencyCode' => $account->accountCurrencyCode], $path);
        if ($errors !== []) {
            return $errors;
        }

        if ($account->accountNumber === '') {
            $errors[] = "{$path}.accountNumber is required.";
        } elseif (preg_match('/\s/u', $account->accountNumber) === 1) {
            $errors[] = "{$path}.accountNumber must not contain spaces.";
        }

        if (! self::isCurrency($account->accountCurrencyCode)) {
            $errors[] = "{$path}.accountCurrencyCode must be a three-letter ISO code, got '{$account->accountCurrencyCode}'.";
        }

        return $errors;
    }

    /**
     * @return list<string>
     */
    public static function money(Money $money, string $path): array
    {
        $errors = self::text(['amount' => $money->amount, 'currency' => $money->currency], $path);
        if ($errors !== []) {
            return $errors;
        }

        if (preg_match(self::AMOUNT, $money->amount) !== 1) {
            $errors[] = "{$path}.amount must be a decimal with at most 13 digits before the point and 2 after it, without leading zeros, got '{$money->amount}'.";
        } elseif (trim($money->amount, '0.') === '') {
            $errors[] = "{$path}.amount must be greater than 0.";
        }

        if (! self::isCurrency($money->currency)) {
            $errors[] = "{$path}.currency must be a three-letter ISO code, got '{$money->currency}'.";
        }

        return $errors;
    }

    /**
     * Rules for one order, shared by single and batch orders.
     *
     * @return list<string>
     */
    public static function order(SingleTransferOrder|BatchTransferOrder $order, string $path): array
    {
        $texts = [
            'description' => $order->description,
            'additionalDescription' => $order->additionalDescription,
            'beneficiaryName' => $order->beneficiaryName,
            'beneficiaryTaxCode' => $order->beneficiaryTaxCode,
            'beneficiaryAddress' => $order->beneficiaryAddress,
            'beneficiaryBankCode' => $order->beneficiaryBankCode,
            'beneficiaryBankName' => $order->beneficiaryBankName,
            'taxpayerCode' => $order->taxpayerCode,
            'taxpayerName' => $order->taxpayerName,
            'treasuryCode' => $order->treasuryCode,
        ];
        if ($order instanceof SingleTransferOrder) {
            $texts['intermediaryBankCode'] = $order->intermediaryBankCode;
            $texts['intermediaryBankName'] = $order->intermediaryBankName;
        }

        $errors = self::text($texts, $path);
        if ($errors !== []) {
            return $errors;
        }

        if ($order->position !== null && $order->position < 1) {
            $errors[] = "{$path}.position must be greater than 0.";
        }

        if ($order->documentNumber !== null && $order->documentNumber < 0) {
            $errors[] = "{$path}.documentNumber must not be negative.";
        }

        if (self::blank($order->description)) {
            $errors[] = "{$path}.description is required.";
        } elseif (mb_strlen($order->description, 'UTF-8') > self::MAX_DESCRIPTION) {
            $errors[] = "{$path}.description is longer than ".self::MAX_DESCRIPTION.' characters.';
        }

        if ($order->additionalDescription !== null && mb_strlen($order->additionalDescription, 'UTF-8') > self::MAX_ADDITIONAL_DESCRIPTION) {
            $errors[] = "{$path}.additionalDescription is longer than ".self::MAX_ADDITIONAL_DESCRIPTION.' characters.';
        }

        if ($order->transferType === TransferType::Treasury) {
            if ($order->creditAccount !== null) {
                $errors[] = "{$path}.creditAccount is not used for a TreasuryTransfer.";
            }
            if ($order->amount->currency !== 'GEL') {
                $errors[] = "{$path}: a TreasuryTransfer must be in GEL.";
            }
            if ($order->treasuryCode === null || preg_match('/^\d{9}\z/', $order->treasuryCode) !== 1) {
                $errors[] = "{$path}.treasuryCode must be exactly 9 digits for a TreasuryTransfer.";
            }
        } elseif ($order->creditAccount === null) {
            $errors[] = "{$path}.creditAccount is required for {$order->transferType->value}.";
        }

        if ($order->transferType === TransferType::ToOtherBankForeignCurrency) {
            if ($order->chargeDetails === null) {
                $errors[] = "{$path}.chargeDetails (SHA or OUR) is required for TransferToOtherBankForeignCurrency.";
            }
            foreach (['beneficiaryName', 'beneficiaryAddress', 'beneficiaryBankCode'] as $field) {
                if (self::blank($texts[$field])) {
                    $errors[] = "{$path}.{$field} is required for TransferToOtherBankForeignCurrency.";
                }
            }
        }

        return $errors;
    }

    /**
     * Rules across the orders of one request.
     *
     * @param  list<SingleTransferOrder>|list<BatchTransferOrder>  $orders
     * @return list<string>
     */
    public static function orders(array $orders, string $path, int $max): array
    {
        if ($orders === []) {
            return ["{$path} must not be empty."];
        }

        $errors = [];

        if (count($orders) > $max) {
            $errors[] = "{$path} holds ".count($orders)." orders, at most {$max} are allowed.";
        }

        $positions = array_map(static fn (SingleTransferOrder|BatchTransferOrder $order): ?int => $order->position, $orders);
        $given = array_filter($positions, static fn (?int $position): bool => $position !== null);

        if ($given !== [] && count($given) !== count($orders)) {
            $errors[] = "{$path}: if position is given for one order it must be given for all.";
        }

        if (count($given) !== count(array_unique($given))) {
            $errors[] = "{$path}: position must be unique.";
        }

        return $errors;
    }

    /**
     * An external id, trimmed, or null when none was given.
     *
     * @return array{0: string|null, 1: list<string>} The id and the broken rules.
     */
    public static function externalId(int|string|null $id, string $path): array
    {
        if ($id === null) {
            return [null, []];
        }

        $id = trim((string) $id);

        if (preg_match(self::EXTERNAL_ID, $id) !== 1) {
            return [$id, ["{$path} must be 1 to 64 letters, digits, '.', '_' or '-', starting with a letter or digit."]];
        }

        return [$id, []];
    }

    /**
     * Every text must be valid UTF-8, or the JSON body could not be written.
     *
     * @param  array<string, string|null>  $fields
     * @return list<string>
     */
    public static function text(array $fields, string $path): array
    {
        $errors = [];
        foreach ($fields as $field => $value) {
            if ($value !== null && ! mb_check_encoding($value, 'UTF-8')) {
                $errors[] = "{$path}.{$field} is not valid UTF-8.";
            }
        }

        return $errors;
    }

    public static function isCurrency(string $code): bool
    {
        return preg_match('/^[A-Z]{3}\z/', $code) === 1;
    }

    public static function blank(?string $value): bool
    {
        return $value === null || trim($value) === '';
    }
}
