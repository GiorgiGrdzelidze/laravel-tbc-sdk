<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Transfers\Endpoints;

use GiorgiGrdzelidze\TbcSdk\Contracts\HttpClientContract;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcConnectionException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcDuplicatedTransferException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcInvalidArgumentException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcSdkException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcTransferOutcomeUnknownException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcUnexpectedResponseException;
use GiorgiGrdzelidze\TbcSdk\Support\Value;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\FailedTransferDto;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\SingleTransferOrder;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\SingleTransferResultDto;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\SucceededTransferDto;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\TransferStatusDto;
use GiorgiGrdzelidze\TbcSdk\Transfers\Support\Identifier;
use GiorgiGrdzelidze\TbcSdk\Transfers\Support\TransferRules;
use Throwable;

/**
 * Single transfer orders: import (up to 10 per request), status, id lookup.
 */
final class SingleTransfersEndpoint
{
    public function __construct(
        private readonly HttpClientContract $http,
        private readonly string $baseUrl,
    ) {}

    /**
     * Create up to 10 single transfer orders. Valid orders go through to Business
     * Internet Banking even when others are rejected, so read both lists. The
     * answer must have an entry for every order sent, and every accepted order
     * must carry its transfer id.
     *
     * The request is sent once. When its outcome is unknown the orders may exist:
     * TbcTransferOutcomeUnknownException is thrown, and each order must be looked
     * up with findId() before it is sent again.
     *
     * @param  SingleTransferOrder|array<SingleTransferOrder>  $orders
     *
     * @throws TbcInvalidArgumentException Nothing was sent.
     * @throws TbcDuplicatedTransferException
     * @throws TbcTransferOutcomeUnknownException
     */
    public function import(SingleTransferOrder|array $orders): SingleTransferResultDto
    {
        $orders = $orders instanceof SingleTransferOrder ? [$orders] : $orders;

        $errors = [];
        foreach ($orders as $index => $order) {
            if (! $order instanceof SingleTransferOrder) {
                $errors[] = "singleTransferOrders[{$index}] must be a SingleTransferOrder.";
            }
        }

        /** @var list<SingleTransferOrder> $orders */
        $orders = array_values($orders);
        $externalIds = [];

        if ($errors === []) {
            $errors = TransferRules::orders($orders, 'singleTransferOrders', TransferRules::MAX_SINGLE_ORDERS);

            foreach ($orders as $order) {
                if ($order->transferExternalId !== null) {
                    $externalIds[] = $order->transferExternalId;
                }
            }

            if (count($externalIds) !== count(array_unique($externalIds))) {
                $errors[] = 'singleTransferOrders: transferExternalId must be unique within the request.';
            }
        }

        if ($errors !== []) {
            throw TbcInvalidArgumentException::fromErrors('Invalid single transfer request', $errors);
        }

        try {
            $data = $this->http->post('transfers', $this->baseUrl.'/bab/v1/transfers/single', [
                'singleTransferOrders' => array_map(static fn (SingleTransferOrder $order): array => $order->toArray(), $orders),
            ]);

            $result = SingleTransferResultDto::fromArray($data);
            self::assertEveryOrderAnswered($result, $orders);

            return $result;
        } catch (TbcSdkException $e) {
            throw TbcTransferOutcomeUnknownException::causedBy($e) ? new TbcTransferOutcomeUnknownException($externalIds, $e) : $e;
        } catch (Throwable $e) {
            throw new TbcTransferOutcomeUnknownException(
                $externalIds,
                TbcConnectionException::causedBy('POST', $this->baseUrl.'/bab/v1/transfers/single', $e),
            );
        }
    }

    /**
     * Status of a single transfer by the bank's transfer id.
     *
     * @throws TbcInvalidArgumentException
     * @throws TbcUnexpectedResponseException
     */
    public function status(int|string $transferId): TransferStatusDto
    {
        $id = Identifier::internal($transferId, 'transferId');

        return TransferStatusDto::fromArray(
            $this->http->get('transfers', $this->baseUrl.'/bab/v1/transfers/single/'.$id.'/status'),
        );
    }

    /**
     * The bank's transfer id for the transferExternalId sent with the order.
     *
     * @throws TbcInvalidArgumentException
     * @throws TbcUnexpectedResponseException
     */
    public function findId(int|string $transferExternalId): int
    {
        $id = Identifier::external($transferExternalId, 'transferExternalId');
        $data = $this->http->get('transfers', $this->baseUrl.'/bab/v1/transfers/single/'.$id);

        return Value::requiredInt($data, 'transferId', 'the transfer id lookup');
    }

    /**
     * Every order sent must have one answer: by its position when positions were
     * sent, by count otherwise. Entries for positions that were not sent are kept,
     * since TBC's own sandbox scenario 7 answers four results for three orders. A
     * position listed as both accepted and rejected, or accepted under two ids,
     * is no answer.
     *
     * @param  list<SingleTransferOrder>  $orders
     *
     * @throws TbcUnexpectedResponseException
     */
    private static function assertEveryOrderAnswered(SingleTransferResultDto $result, array $orders): void
    {
        $entries = [...$result->succeeded, ...$result->failed];
        $problem = count($entries) >= count($orders) ? null : 'it answered for '.count($entries).' of '.count($orders).' orders';

        if ($problem === null) {
            $answered = array_map(static fn (SucceededTransferDto|FailedTransferDto $entry): ?int => $entry->position, $entries);
            $missing = [];
            foreach ($orders as $order) {
                if ($order->position !== null && ! in_array($order->position, $answered, true)) {
                    $missing[] = $order->position;
                }
            }
            if ($missing !== []) {
                $problem = 'no answer for position '.implode(', ', $missing);
            }
        }

        if ($problem === null) {
            $contradicting = self::contradictingPositions($result);
            if ($contradicting !== []) {
                $problem = 'position '.implode(', ', $contradicting).' is answered more than once with different results';
            }
        }

        if ($problem !== null) {
            throw new TbcUnexpectedResponseException("TBC's answer to the single transfer import is incomplete: {$problem}.");
        }
    }

    /**
     * @return list<int>
     */
    private static function contradictingPositions(SingleTransferResultDto $result): array
    {
        $accepted = [];
        $contradicting = [];

        foreach ($result->succeeded as $entry) {
            if ($entry->position === null) {
                continue;
            }
            if (isset($accepted[$entry->position]) && $accepted[$entry->position] !== $entry->transferId) {
                $contradicting[$entry->position] = true;
            }
            $accepted[$entry->position] = $entry->transferId;
        }

        foreach ($result->failed as $entry) {
            if ($entry->position !== null && isset($accepted[$entry->position])) {
                $contradicting[$entry->position] = true;
            }
        }

        return array_keys($contradicting);
    }
}
