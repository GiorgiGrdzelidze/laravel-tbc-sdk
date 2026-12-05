<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Tests\Unit;

use GiorgiGrdzelidze\TbcSdk\Accounts\Dto\MovementDto;
use GiorgiGrdzelidze\TbcSdk\Accounts\Dto\MovementsPageDto;
use GiorgiGrdzelidze\TbcSdk\Accounts\Enums\IdentificationDocumentType;
use GiorgiGrdzelidze\TbcSdk\Accounts\Enums\MovementStatus;
use GiorgiGrdzelidze\TbcSdk\Accounts\Enums\TransactionType;
use GiorgiGrdzelidze\TbcSdk\Support\Amount;
use GiorgiGrdzelidze\TbcSdk\Tests\TestCase;

final class MovementDtoTest extends TestCase
{
    public function test_guide_example_maps_every_field(): void
    {
        $data = $this->fixture('accounts/movements_guide')['transactions'][0];
        $m = MovementDto::fromArray($data);

        $this->assertSame('018745219864.1', $m->movementId);
        $this->assertNull($m->paymentId);
        $this->assertSame('18745219864', $m->externalPaymentId);
        $this->assertSame('1280.75', $m->amount);
        $this->assertSame(128075, $m->amountInMinorUnits());
        $this->assertSame('GEL', $m->currency);
        $this->assertSame('Invoice payment', $m->purpose);
        $this->assertTrue($m->isDebit);
        $this->assertFalse($m->isCredit());
        $this->assertSame('-1280.75', $m->signedAmount());
        $this->assertSame(-128075, $m->signedAmountInMinorUnits());
        $this->assertSame('Test Company LLC', $m->customerAccountInfo->accountName);
        $this->assertSame('GE29TB1234567890123456', $m->customerAccountInfo->accountIban);
        $this->assertSame('2026-04-22T00:00:00', $m->documentDate);
        $this->assertNull($m->exchangeRate);
        $this->assertSame('Test Partner LLC TBCBGE22 GE61TB9876543210987654 Invoice #INV-2026-042', $m->additionalInformation);
        $this->assertSame('GIB', $m->opCode);
        $this->assertSame('GE61TB9876543210987654', $m->partnerAccountInfo->accountIban);
        $this->assertSame('TBCBGE22', $m->partnerAccountInfo->bankCode);
        $this->assertSame('JSC TBC Bank', $m->partnerAccountInfo->bankName);
        $this->assertNull($m->partnerAccountInfo->treasuryCode);
        $this->assertSame('Test Partner LLC', $m->partnerAccountInfo->partnerName);
        $this->assertNull($m->partnerAccountInfo->docTypeId);
        $this->assertNull($m->partnerAccountInfo->documentType());
        $this->assertNull($m->partnerAccountInfo->personalNumber);
        $this->assertNull($m->partnerAccountInfo->documentNumber);
        $this->assertSame('204567891', $m->partnerAccountInfo->taxCode);
        $this->assertNull($m->intermediaryBankCode);
        $this->assertNull($m->intermediaryBankName);
        $this->assertSame(0, $m->statusCode);
        $this->assertSame(MovementStatus::Authorized, $m->status());
        $this->assertTrue($m->isAuthorized());
        $this->assertSame('2026-04-22T00:00:00', $m->date);
        $this->assertSame(0, $m->parentExternalPaymentId);
        $this->assertSame('TRN-2026-874521', $m->transactionReference);
        $this->assertSame('Invoice #INV-2026-042', $m->additionalDescription);
        $this->assertSame('DOC-452198', $m->documentNumber);
        $this->assertNull($m->chargeDetail);
        $this->assertSame('204123456', $m->taxpayerCode);
        $this->assertSame('Test Company LLC', $m->taxpayerName);
        $this->assertSame(30, $m->transactionType);
        $this->assertSame(TransactionType::OutgoingTransferOrCashWithdrawal, $m->type());
        $this->assertSame($data, $m->raw);
    }

    public function test_to_array_round_trips_both_documented_examples(): void
    {
        foreach (['accounts/movements_guide', 'accounts/movements_reference'] as $fixture) {
            $data = $this->fixture($fixture)['transactions'][0];
            $array = MovementDto::fromArray($data)->toArray();

            $this->assertSame(Amount::parse($data['amount']), $array['amount'], $fixture);
            unset($data['amount'], $array['amount']);
            $this->assertEquals($data, $array, $fixture);
        }
    }

    public function test_reference_example_values(): void
    {
        $m = MovementDto::fromArray($this->fixture('accounts/movements_reference')['transactions'][0]);

        $this->assertSame('REF-2026-78452136', $m->paymentId);
        $this->assertSame('250', $m->amount);
        $this->assertSame('1.0000', $m->exchangeRate);
        $this->assertSame('2026-04-01T00:00:00+04:00', $m->date);
        $this->assertSame('SHA', $m->chargeDetail);
        $this->assertSame('02020202020', $m->partnerAccountInfo->treasuryCode);
    }

    public function test_short_reference_example_of_movement_by_id(): void
    {
        $m = MovementDto::fromArray($this->fixture('accounts/movement_by_id_reference')['transaction']);

        $this->assertSame('000078452136.1', $m->movementId);
        $this->assertNull($m->customerAccountInfo->accountIban);
        $this->assertNull($m->partnerAccountInfo->accountIban);
        $this->assertNull($m->documentNumber);
    }

    public function test_credit_movement_with_exchange_rate_text_and_document_type(): void
    {
        $m = MovementDto::fromArray([
            'movementId' => '018716808825.2',
            'amount' => '317.5',
            'currency' => 'GEL',
            'isDebit' => false,
            'exchangeRate' => '1 EUR = 3.175 GEL',
            'statusCode' => 2,
            'transactionType' => 5,
            'partnerAccountInfo' => ['docTypeId' => '11'],
        ]);

        $this->assertTrue($m->isCredit());
        $this->assertSame('317.5', $m->signedAmount());
        $this->assertSame(31750, $m->signedAmountInMinorUnits());
        $this->assertSame('1 EUR = 3.175 GEL', $m->exchangeRate);
        $this->assertSame(MovementStatus::WaitingForAuthorization, $m->status());
        $this->assertFalse($m->isAuthorized());
        $this->assertSame(TransactionType::CurrencyExchange, $m->type());
        $this->assertSame(11, $m->partnerAccountInfo->docTypeId);
        $this->assertSame(IdentificationDocumentType::IdCard, $m->partnerAccountInfo->documentType());
    }

    public function test_unknown_codes_and_missing_optional_fields_stay_null(): void
    {
        $required = ['movementId' => '1.1', 'amount' => 5, 'currency' => 'GEL', 'isDebit' => true];
        $m = MovementDto::fromArray($required + ['statusCode' => 9, 'transactionType' => 99, 'partnerAccountInfo' => ['docTypeId' => 'ID_CARD'], 'customerAccountInfo' => 'x']);

        $this->assertNull($m->status());
        $this->assertNull($m->type());
        $this->assertNull($m->partnerAccountInfo->docTypeId);
        $this->assertNull($m->customerAccountInfo->accountName);
        $this->assertNull(MovementDto::fromArray($required)->statusCode);
        $this->assertNull(MovementDto::fromArray($required)->status());
        $this->assertNull(MovementDto::fromArray($required)->type());
    }

    public function test_page_keeps_pager_values_from_strings(): void
    {
        $row = ['movementId' => '1.1', 'amount' => 5, 'currency' => 'GEL', 'isDebit' => true];
        $page = MovementsPageDto::fromArray(['transactions' => [$row], 'pager' => [['pageIndex' => '1', 'pageSize' => 20.0]], 'total' => 1]);

        $this->assertSame(1, $page->count());
        $this->assertSame([
            'transactions' => [$page->transactions[0]->toArray()],
            'pager' => [['pageIndex' => 1, 'pageSize' => 20]],
            'total' => 1,
        ], $page->toArray());
    }

    public function test_lenient_values_from_strings(): void
    {
        $required = ['movementId' => '1.1', 'amount' => '5', 'currency' => 'GEL'];
        $m = MovementDto::fromArray($required + ['isDebit' => 'true', 'statusCode' => 1.5, 'parentExternalPaymentId' => 18745219864.0]);

        $this->assertTrue($m->isDebit);
        $this->assertNull($m->statusCode);
        $this->assertSame(18745219864, $m->parentExternalPaymentId);
        $this->assertFalse(MovementDto::fromArray($required + ['isDebit' => 'false'])->isDebit);
    }

    public function test_enum_values_match_the_documented_codes(): void
    {
        $this->assertSame([0, 1, 2], array_map(static fn (MovementStatus $s): int => $s->value, MovementStatus::cases()));
        $this->assertSame([1, 5, 20, 30, 31, 32, 33], array_map(static fn (TransactionType $t): int => $t->value, TransactionType::cases()));
        $this->assertSame(
            [0, 1, 2, 3, 4, 5, 6, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22],
            array_map(static fn (IdentificationDocumentType $t): int => $t->value, IdentificationDocumentType::cases()),
        );
    }
}
