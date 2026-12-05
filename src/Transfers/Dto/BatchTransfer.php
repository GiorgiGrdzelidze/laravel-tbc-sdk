<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Transfers\Dto;

use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcInvalidArgumentException;
use GiorgiGrdzelidze\TbcSdk\Transfers\Support\TransferRules;

/**
 * Body of POST /bab/v1/transfers/batch: one batch of up to 1000 orders from one debit account.
 *
 * Give the batch a batchTransferExternalId so it can be found again when the
 * answer was lost. It is trimmed here and must be 1 to 64 letters, digits, ".",
 * "_" or "-".
 */
final readonly class BatchTransfer
{
    /** @var list<BatchTransferOrder> */
    public array $transferOrders;

    public ?string $batchTransferExternalId;

    /**
     * @param  array<BatchTransferOrder>  $transferOrders  Sent as a list, in the order given.
     * @param  string|null  $validateReceiverIdentifier  Listed by TBC without its allowed values; sent as given.
     *
     * @throws TbcInvalidArgumentException
     */
    public function __construct(
        public AccountIdentification $debitAccount,
        array $transferOrders,
        int|string|null $batchTransferExternalId = null,
        public ?string $batchName = null,
        public ?string $validateReceiverIdentifier = null,
    ) {
        $errors = [];

        foreach ($transferOrders as $index => $order) {
            if (! $order instanceof BatchTransferOrder) {
                $errors[] = "transferOrders[{$index}] must be a BatchTransferOrder.";
            }
        }

        /** @var list<BatchTransferOrder> $orders */
        $orders = array_values($transferOrders);
        $this->transferOrders = $orders;

        if ($errors === []) {
            $errors = TransferRules::orders($orders, 'transferOrders', TransferRules::MAX_BATCH_ORDERS);
        }

        [$this->batchTransferExternalId, $idErrors] = TransferRules::externalId($batchTransferExternalId, 'batchTransferExternalId');
        $errors = [
            ...$errors,
            ...$idErrors,
            ...TransferRules::text(['batchName' => $batchName, 'validateReceiverIdentifier' => $validateReceiverIdentifier], 'batch'),
        ];

        if ($errors !== []) {
            throw TbcInvalidArgumentException::fromErrors('Invalid batch transfer', $errors);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'batchTransferExternalId' => $this->batchTransferExternalId,
            'batchName' => $this->batchName,
            'debitAccount' => $this->debitAccount->toArray(),
            'transferOrders' => array_map(static fn (BatchTransferOrder $order): array => $order->toArray(), $this->transferOrders),
            'validateReceiverIdentifier' => $this->validateReceiverIdentifier,
        ], static fn (mixed $value): bool => $value !== null);
    }
}
