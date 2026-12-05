# Laravel TBC SDK

A Laravel SDK for **TBC Bank Business Integration Services (BIS)**: account movements, statements and balances, and single and batch transfer orders.

[![Latest Version on Packagist](https://img.shields.io/packagist/v/giorgigrdzelidze/laravel-tbc-sdk.svg)](https://packagist.org/packages/giorgigrdzelidze/laravel-tbc-sdk)
[![Tests](https://github.com/GiorgiGrdzelidze/laravel-tbc-sdk/actions/workflows/ci.yml/badge.svg)](https://github.com/GiorgiGrdzelidze/laravel-tbc-sdk/actions/workflows/ci.yml)
[![PHPStan](https://img.shields.io/badge/PHPStan-level%20max-brightgreen.svg)](phpstan.neon)
[![License](https://img.shields.io/packagist/l/giorgigrdzelidze/laravel-tbc-sdk.svg)](LICENSE.md)

- **Exact money.** Amounts are decimal strings read digit for digit from the raw JSON, never floats, with exact conversion to minor units. Request amounts are written to the JSON body exactly as you give them.
- **Never pays twice.** A transfer is sent once. When its outcome is unknown the SDK says so with one exception, and you look the order up before sending it again.
- **Nothing made up.** An answer that is not a JSON object, or lacks a field the result needs, is an error, not a balance of 0 or an empty list.
- **Typed errors** for every error TBC documents, with the trace id to quote to TBC support.
- **Checked before sending.** Every documented transfer rule is validated locally, and all broken rules are reported together.
- **Tested against TBC's own examples.** Every documented sandbox scenario is rebuilt with the SDK and compared with the documentation: account URLs character for character, transfer bodies field for field. No test calls TBC. The accounts part was also run against the live API: see [what has been checked](#what-has-been-checked-against-the-live-api).

TBC's API documentation: [developers.tbcbank.ge](https://developers.tbcbank.ge/docs/bis-overview).

## Contents

- [Supported endpoints](#supported-endpoints)
- [Requirements](#requirements)
- [Installation](#installation)
- [Configuration](#configuration)
- [Quick start](#quick-start)
- [Accounts](#accounts)
- [Money](#money)
- [Transfers](#transfers)
- [Never pay twice](#never-pay-twice)
- [Errors](#errors)
- [Retries and timeouts](#retries-and-timeouts)
- [Tokens](#tokens)
- [Testing your application](#testing-your-application)
- [The sandbox](#the-sandbox)
- [Security](#security)
- [Where TBC's docs disagree](#where-tbcs-docs-disagree)
- [Testing the package](#testing-the-package)

## Supported endpoints

| Part | Endpoint | SDK call |
|------|----------|----------|
| Authentication | `POST /oauth/token` | handled for you |
| Accounts | `GET /bab/v1/accounts/movements` | `accounts()->movements()->page()` / `stream()` |
| Accounts | `GET /bab/v1/accounts/movements/{id}` | `accounts()->movements()->find()` |
| Accounts | `GET /bab/v1/accounts/statements` | `accounts()->statement()->get()` |
| Accounts | `GET /bab/v1/accounts/{iban}/balances/{currency}` | `accounts()->balance()->get()` |
| Transfers | `POST /bab/v1/transfers/single` | `transfers()->single()->import()` |
| Transfers | `GET /bab/v1/transfers/single/{transferId}/status` | `transfers()->single()->status()` |
| Transfers | `GET /bab/v1/transfers/single/{transferExternalId}` | `transfers()->single()->findId()` |
| Transfers | `POST /bab/v1/transfers/batch` | `transfers()->batch()->import()` |
| Transfers | `GET /bab/v1/transfers/batch/{batchId}/status` | `transfers()->batch()->status()` |
| Transfers | `GET /bab/v1/transfers/batch/{batchTransferExternalId}` | `transfers()->batch()->findId()` |

### What has been checked against the live API

The accounts part was run against TBC's production API in December 2026, with an integration that has the statement permission only:

- the token request, the balance, a page of movements, the stream over several pages, one movement by its id, the statement summary and `lastMovementTimestamp` all answer as documented;
- over five years of one account, month by month, the debit and credit sums of the movements equal the statement's `debitSum` and `creditSum`, and every month's closing balance is the next month's opening balance;
- the pager arrives as an array holding one object;
- amounts arrive with one, two or four decimal places (`71.4`, `10010.0`, `5003.6600`), which is why the SDK keeps them as the bank wrote them;
- a period of a whole year is accepted in one request;
- for periods older than about five years the list of movements came back empty while the statement summary still answered with balances and sums. TBC does not document this limit, so treat an empty old period as "not available through the API", not as "nothing happened".

The transfers part has not been run against the live API or the sandbox yet. It is built and tested against the request and response examples in TBC's documentation only; try it in the sandbox with your own integration before sending real orders.

## Requirements

- PHP 8.3, 8.4 or 8.5 with `ext-json` and `ext-mbstring`
- Laravel 12 or 13

## Installation

```bash
composer require giorgigrdzelidze/laravel-tbc-sdk
```

The service provider and the `Tbc` facade are discovered automatically. To publish the config file:

```bash
php artisan vendor:publish --tag=tbc-sdk-config
```

## Configuration

```dotenv
TBC_ENVIRONMENT=production
TBC_CLIENT_ID=
TBC_CLIENT_SECRET=
```

| Variable | Default | Meaning |
|----------|---------|---------|
| `TBC_ENVIRONMENT` | `production` | `production` uses `https://api.tbcbank.ge`, `test` (or `sandbox`) uses `https://test-api.tbcbank.ge` |
| `TBC_BASE_URL` | empty | Overrides the host of the environment; must be `https` |
| `TBC_TOKEN_URL` | empty | Overrides the token URL; defaults to the base URL + `/oauth/token` |
| `TBC_CLIENT_ID` | empty | Client ID of the API integration |
| `TBC_CLIENT_SECRET` | empty | Client Secret of the API integration |
| `TBC_ACCOUNTS_SCOPE` | `bab_accounts` | Scope of the token for account calls |
| `TBC_TRANSFERS_SCOPE` | `bab_transfers` | Scope of the token for transfer calls |
| `TBC_HTTP_TIMEOUT` | `30` | Seconds a request may take, at least 1 |
| `TBC_HTTP_CONNECT_TIMEOUT` | `10` | Seconds to wait for the connection, at least 1 |
| `TBC_HTTP_RETRY_TIMES` | `2` | Attempts for a GET when the request fails in transit or TBC answers 502, 503 or 504; at least 1. A transfer is always sent once. |
| `TBC_HTTP_RETRY_SLEEP_MS` | `250` | Milliseconds between those attempts |
| `TBC_TOKEN_CACHE_STORE` | default store | A store from `config/cache.php`, e.g. `redis` |
| `TBC_TOKEN_CACHE_PREFIX` | `tbc-sdk:token:` | Prefix of the token cache keys |
| `TBC_TOKEN_CACHE_SAFETY_TTL` | `60` | A token is renewed this many seconds before it expires; 0 or more |

The configuration is checked when the client is first resolved: an unknown environment, a URL that is not `https`, an empty scope, or a timeout, retry or TTL value out of range throws `TbcConfigurationException`. Missing credentials and a cache store that is unknown or fails are reported, with the same exception, on the first call that needs a token.

### Where the credentials come from

- **Production**: an admin user of the company opens the API Integration page in TBC Business Internet Banking, creates an integration, links an active Business Internet Banking user, chooses the permissions ("Viewing transaction history and account statements" and/or "Transaction initiation"), confirms with an SMS code and receives the Client ID and Secret. The linked user also needs the matching permission in Business Internet Banking.
- **Test**: see [The sandbox](#the-sandbox).

Test and production credentials are separate, and each works only in its own environment.

## Quick start

```php
use Carbon\CarbonImmutable;
use GiorgiGrdzelidze\TbcSdk\Facades\Tbc;

$balance = Tbc::accounts()->balance()->get('GE48TB7873440574631292', 'GEL');

$balance->availableBalance;               // "1702.30", an exact decimal string
$balance->availableBalanceInMinorUnits(); // 170230

foreach (Tbc::accounts()->movements()->stream(from: CarbonImmutable::parse('2026-06-01'), to: CarbonImmutable::parse('2026-06-30')) as $movement) {
    $movement->movementId;      // "018745219864.1"
    $movement->signedAmount();  // "-1280.75" for a debit
}
```

The facade and the client are the same object; inject `GiorgiGrdzelidze\TbcSdk\TbcClient` where you prefer dependency injection:

```php
use GiorgiGrdzelidze\TbcSdk\TbcClient;

$tbc = app(TbcClient::class);
$tbc->accounts()->balance()->get('GE48TB7873440574631292', 'USD');
```

## Accounts

Every accounts method takes its arguments in the same order: account, currency, period, then paging. Named arguments keep a call readable when you leave some out.

### Movements, one page

```php
use Carbon\CarbonImmutable;
use GiorgiGrdzelidze\TbcSdk\Facades\Tbc;

$from = CarbonImmutable::parse('2026-04-01');
$to = CarbonImmutable::parse('2026-04-30');

$page = Tbc::accounts()->movements()->page('GE29TB1234567890123456', 'GEL', $from, $to, pageIndex: 0, pageSize: 700);

$page->total;          // movements matching the filter, across all pages
$page->transactions;   // list<MovementDto>
$page->pager;          // list<PagerDto>; TBC sends the pager as an array
$page->pageIndex();    // from the first pager entry, or null
$page->count();        // movements on this page
```

Leave the account out to get every account of the integration:

```php
$page = Tbc::accounts()->movements()->page(from: $from, to: $to, pageSize: 100);
```

`PageIndex` starts at 0 and `PageSize` is at most 700. TBC uses only the date part of `PeriodFrom` and `PeriodTo`, so the SDK sends `Y-m-d`. The query is written in the order TBC documents it, e.g. `?AccountNumber=…&AccountCurrencyCode=GEL&PeriodFrom=2026-06-01&PeriodTo=2026-06-30&PageIndex=0&PageSize=100`.

### Movements, every page

```php
foreach (Tbc::accounts()->movements()->stream('GE29TB1234567890123456', 'GEL', $from, $to) as $movement) {
    $movement->movementId;           // "018745219864.1": .1 is the debit side, .2 the credit side
    $movement->amount;               // "1280.75"
    $movement->signedAmount();       // "-1280.75" for a debit
    $movement->amountInMinorUnits(); // 128075
    $movement->isDebit;
    $movement->currency;
    $movement->purpose;
    $movement->date;                 // "2026-04-22T00:00:00", as TBC sends it
    $movement->status();             // MovementStatus::Authorized, or null for an unknown code
    $movement->type();               // TransactionType::Income, ...
    $movement->partnerAccountInfo->partnerName;
    $movement->partnerAccountInfo->taxCode;
    $movement->customerAccountInfo->accountIban;
    $movement->raw;                  // the record as decoded, amounts as exact strings
}
```

`stream()` loads pages lazily until it has received `total` different movements, a page comes back empty, or a page brings nothing new. A result of exactly 700 movements takes one request.

The list can change while its pages are read. A movement that shows up on two pages, because a new one pushed the list along, is yielded once and is not counted twice, and the stream keeps reading until it has `total` different movements. If the pages end before that, a movement may have been skipped: the stream throws `TbcMovementListChangedException` (`$received`, `$total`) after the last movement it could yield. The movements already yielded are valid; read the stream again and upsert by `movementId`. The same exception stops a bank that answers the same page over and over. What the stream cannot notice is a movement that left the list while it was read; for a sync that must not miss anything, use `lastMovementTimestamp` with a margin, as below.

### One movement

```php
$movement = Tbc::accounts()->movements()->find('018745219864.1');
```

### Incremental sync with LastMovementTimeStamp

`lastMovementTimestamp` returns the movements created or changed after a moment. TBC reads it in its own time zone, Asia/Tbilisi; the SDK converts your moment to Tbilisi time and sends `2026-06-09T15:23:12.000`, or the date alone (`2026-06-09`) when the time is midnight, as in TBC's sandbox scenario. It cannot be combined with the account or the period.

```php
use GiorgiGrdzelidze\TbcSdk\Accounts\Endpoints\MovementsEndpoint;

$lastSync = CarbonImmutable::parse('2026-06-09', MovementsEndpoint::TIMEZONE);
$startedAt = CarbonImmutable::now();

foreach (Tbc::accounts()->movements()->stream(lastMovementTimestamp: $lastSync) as $movement) {
    // upsert by $movement->movementId: a changed movement comes back with the same id
}

// store $startedAt, minus a small margin, as the next $lastSync
```

### Statement

```php
$statement = Tbc::accounts()->statement()->get('GE12TB7189885380696572', 'GEL', $from, $to);

$statement->openingBalance;               // "0"
$statement->closingBalance;               // "-8.90"
$statement->creditSum;                    // "10172.6"
$statement->debitSum;                     // "10181.50"
$statement->closingBalanceInMinorUnits(); // -890
```

### Balance

```php
$balance = Tbc::accounts()->balance()->get('GE48TB7873440574631292', 'GEL');

$balance->currentBalance;
$balance->availableBalance;   // use as given; TBC says not to derive it from the other fields
$balance->overdraftLimit;     // null when there is none
```

Checked before sending (`TbcInvalidArgumentException`, nothing is sent): an account needs its currency and the other way round, `PageSize` is 1 to 700, `PageIndex` is not negative, the period does not run backwards, and `lastMovementTimestamp` stands alone.

## Money

**Responses.** Every amount (balances, statement totals, movement amounts) is a `string` holding the decimal exactly as TBC wrote it in the JSON: `1702.30` stays `"1702.30"`, `12345678901234567.89` stays `"12345678901234567.89"`. The SDK decodes the raw body itself, so a number never passes through a PHP float; exponent notation, should TBC ever send it, is written out (`1.5E+3` becomes `"1500"`). A missing or unreadable amount throws `TbcUnexpectedResponseException`; it is never replaced by 0. So does a number written with more than 40 digits or with an exponent beyond 40 either way: it is refused, not written out.

For arithmetic, use minor units, or a decimal library such as `brick/math` on the strings:

```php
use GiorgiGrdzelidze\TbcSdk\Support\Amount;

Amount::minorUnits('125.50');      // 12550
Amount::minorUnits('125.5', 3);    // 125500, for a currency with three decimals
Amount::negate('125.50');          // "-125.50"

$balance->availableBalanceInMinorUnits();
$movement->signedAmountInMinorUnits();
```

`minorUnits()` throws `TbcInvalidArgumentException` when the amount has more decimal places than asked for or does not fit in an `int`, instead of rounding. It takes 0 to 18 decimal places and, like `negate()`, an amount of at most 40 digits with an exponent of at most 40 either way.

**Requests.** A transfer amount is a decimal string or an integer: greater than 0, at most 13 digits before the point and 2 after it, no leading zeros, no sign or exponent. TBC does not document a precision per currency; two decimals covers GEL, USD and EUR, the currencies of its examples. The amount is written into the JSON body exactly as given, as a JSON number (`"125.50"` is sent as `125.50`), whatever `serialize_precision` is set to. Floats are not accepted.

```php
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\Money;

new Money('125.50', 'GEL');
new Money(100, 'GEL');
Money::fromMinorUnits(12550, 'GEL');          // amount "125.50"
(new Money('125.50', 'GEL'))->minorUnits();   // 12550
```

## Transfers

The API creates transfer orders. Whether an order is executed depends on the signing and confirmation rules set up in Business Internet Banking.

### Single transfers (up to 10 per request)

```php
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\AccountIdentification;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\Money;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\SingleTransferOrder;
use GiorgiGrdzelidze\TbcSdk\Transfers\Enums\TransferType;

$order = new SingleTransferOrder(
    debitAccount: new AccountIdentification('GE61TB7625533660958000', 'GEL'),
    transferType: TransferType::ToOtherBankNationalCurrency,
    amount: new Money('100.00', 'GEL'),
    description: 'Invoice 42',
    creditAccount: new AccountIdentification('GE90BG0000000589021000', 'GEL'),
    beneficiaryName: 'Test Beneficiary',
    beneficiaryTaxCode: '12345678901',
    position: 1,
    transferExternalId: 'INV-42',
);

$result = Tbc::transfers()->single()->import([$order]);

$result->succeeded;          // list<SucceededTransferDto>, each with the bank's transferId
$result->failed;             // list<FailedTransferDto>, each with the reasons
$result->allSucceeded();
$result->transferIdFor(1);   // transferId of the order sent with position 1
$result->errorsFor(1);       // reasons, or null
```

TBC answers with HTTP 207: valid orders go through even when others in the same request are rejected, so always read both lists. The SDK checks that the answer has an entry for every order sent (by position, or by count when no positions were sent) and that every accepted order carries its id; otherwise the outcome is unknown, see [Never pay twice](#never-pay-twice).

### Transfer types

```php
use GiorgiGrdzelidze\TbcSdk\Transfers\Enums\ChargeDetails;

$debit = new AccountIdentification('GE29TB7777777777777777', 'GEL');

// Between the client's own accounts
$own = new SingleTransferOrder(
    debitAccount: $debit,
    transferType: TransferType::ToOwnAccount,
    amount: new Money('3.45', 'GEL'),
    description: 'Own account transfer',
    creditAccount: new AccountIdentification('GE29TB9999999999999999', 'GEL'),
    transferExternalId: 'OWN-1',
);

// To another account in TBC
$withinBank = new SingleTransferOrder(
    debitAccount: $debit,
    transferType: TransferType::WithinBank,
    amount: new Money('125.50', 'GEL'),
    description: 'Transfer within TBC Bank',
    creditAccount: new AccountIdentification('GE44TB0600051509630000', 'GEL'),
    beneficiaryName: 'Test Company LLC',
    transferExternalId: 'WB-1',
);

// To another bank in a foreign currency: beneficiary details and charge details are required
$foreign = new SingleTransferOrder(
    debitAccount: new AccountIdentification('GE71TB7530433617684000', 'EUR'),
    transferType: TransferType::ToOtherBankForeignCurrency,
    amount: new Money('1', 'EUR'),
    description: 'Invoice 7',
    creditAccount: new AccountIdentification('CZ6508000000192000145000', 'EUR'),
    beneficiaryName: 'Beneficiary Name',
    beneficiaryAddress: 'Beneficiary Address',
    beneficiaryBankCode: '0800',
    chargeDetails: ChargeDetails::Sha,
    transferExternalId: 'FX-1',
);

// To the treasury: GEL only, a 9-digit treasury code, no credit account
$treasury = new SingleTransferOrder(
    debitAccount: $debit,
    transferType: TransferType::Treasury,
    amount: new Money('1', 'GEL'),
    description: 'Treasury payment',
    treasuryCode: '101001000',
    taxpayerCode: '01001010101',      // add both to pay on behalf of a third person
    taxpayerName: 'Taxpayer Name',
    transferExternalId: 'TR-1',
);

Tbc::transfers()->single()->import([$own, $withinBank, $foreign, $treasury]);
```

### Rules checked before sending

All broken rules are collected into one `TbcInvalidArgumentException`, in `$e->errors`, and nothing is sent:

- 1 to 10 single orders, 1 to 1000 batch orders, sent as a JSON list whatever the keys of your array;
- `position` given for every order or for none, unique, above 0;
- `transferExternalId` unique within the request;
- `description` required, at most 140 characters; `additionalDescription` at most 210;
- the amount rules in [Money](#money); account numbers without spaces; three-letter currency codes;
- `TreasuryTransfer`: GEL, a 9-digit `treasuryCode`, no credit account;
- `TransferToOtherBankForeignCurrency`: `beneficiaryName`, `beneficiaryAddress`, `beneficiaryBankCode`, and `chargeDetails` (`ChargeDetails::Sha` or `ChargeDetails::Our`);
- every other type needs a credit account;
- every text is valid UTF-8;
- external ids (`transferExternalId`, `batchTransferExternalId`): 1 to 64 letters, digits, `.`, `_` or `-`, starting with a letter or digit. The id is trimmed once, when the order is built, and that same value is sent and used for lookups. TBC does not document a format; this rule keeps the id safe in the lookup URL as it is.

### Batch transfers (up to 1000 orders)

```php
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\BatchTransfer;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\BatchTransferOrder;

$batch = Tbc::transfers()->batch()->import(new BatchTransfer(
    debitAccount: new AccountIdentification('GE61TB7625533660958000', 'GEL'),
    batchTransferExternalId: 'SALARY-2026-11',
    batchName: 'Salaries November',
    transferOrders: [
        new BatchTransferOrder(
            transferType: TransferType::WithinBank,
            amount: new Money('1500.00', 'GEL'),
            description: 'Salary',
            creditAccount: new AccountIdentification('GE44TB0600051509630000', 'GEL'),
            position: 1,
        ),
        new BatchTransferOrder(
            transferType: TransferType::WithinBank,
            amount: new Money('1250.00', 'GEL'),
            description: 'Salary',
            creditAccount: new AccountIdentification('GE29TB9999999999999999', 'GEL'),
            position: 2,
        ),
    ],
));

$batch->batchTransferId;           // the bank's batch id
$batch->batchTransferExternalId;   // "SALARY-2026-11"
```

### Status and id lookups

```php
use GiorgiGrdzelidze\TbcSdk\Transfers\Enums\BatchTransferStatus;
use GiorgiGrdzelidze\TbcSdk\Transfers\Enums\SingleTransferStatus;

$transferId = $result->transferIdFor(1);
$status = Tbc::transfers()->single()->status($transferId);
$status->status;                                 // the status string as TBC sends it
$status->singleStatus();                         // SingleTransferStatus, or null for a value TBC did not list
$status->singleTransferData?->errorDetailEn;

$batchStatus = Tbc::transfers()->batch()->status($batch->batchTransferId);
$batchStatus->batchStatus() === BatchTransferStatus::FinishedWithErrors;
foreach ($batchStatus->batchTransferData as $line) {
    $line->transferId;                           // int
    $line->status() === SingleTransferStatus::Failed;
    $line->errorDetailEn;
}

Tbc::transfers()->single()->findId('INV-42');            // transferId
Tbc::transfers()->batch()->findId('SALARY-2026-11');     // batchId
```

## Never pay twice

A transfer `POST` is sent once. The SDK never sends it again on its own, with one exception: after a 401, TBC refused the token before it looked at the request, so the request is sent once more with a new token.

When the request may have reached the bank but its answer is lost, or the answer says nothing certain, `import()` throws **`TbcTransferOutcomeUnknownException`**. The orders may exist. Look each one up by its external id before anything is sent again:

```php
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcSdkException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcTransferOutcomeUnknownException;

try {
    $result = Tbc::transfers()->single()->import([$order]);
} catch (TbcTransferOutcomeUnknownException $e) {
    report($e->getPrevious());   // the cause: a timeout, a 5xx, a redirect, an unreadable 2xx

    foreach ($e->externalIds as $externalId) {
        try {
            $transferId = Tbc::transfers()->single()->findId($externalId);   // it exists: never send it again
        } catch (TbcSdkException $lookup) {
            // Not proof that the order is missing. Keep it as unknown, look again later
            // and check Business Internet Banking before anything is sent again.
            report($lookup);
        }
    }
}
```

`findId()` returning an id is certain: the order exists. The opposite is not. TBC documents only the 200 answer of this lookup; what it answers for an external id it does not know, and how soon a new order becomes visible to the lookup, is not documented. So the SDK cannot guarantee that a `TbcNotFoundException` from `findId()` means "not created". Treat it as a hint: wait, look again, and check Business Internet Banking before sending the order again. If you then send it, keep the same external id, so that TBC's duplicate check can still refuse it.

| What happened after the POST | Exception from `import()` | Was it processed? | What to do |
|---|---|---|---|
| The request failed in transit: no connection, a timeout, a connection cut while the answer arrived (also after a 4xx or 5xx status line), or anything else the HTTP layer threw | `TbcTransferOutcomeUnknownException`, cause `TbcConnectionException` | unknown | look up with `findId()` first |
| Any 5xx, and `GENERAL_ERROR`, `SystemError` or `ApplicationError` under any status | `TbcTransferOutcomeUnknownException`, cause `TbcGeneralErrorException` | unknown | look up with `findId()` first |
| A redirect (3xx), a 408, a 409 or a 425 | `TbcTransferOutcomeUnknownException`, cause `TbcHttpException` or the typed exception | unknown | look up with `findId()` first |
| A 2xx that is not a JSON object, does not answer for every order, has an accepted order without its id, or lists one position as both accepted and rejected or under two ids | `TbcTransferOutcomeUnknownException`, cause `TbcUnexpectedResponseException` | unknown | look up with `findId()` first |
| `DUPLICATED_SINGLE_TRANSFER_REQUEST`, under any status | `TbcDuplicatedTransferException` | an order with this external id already exists | look it up with `findId()`; never send it under a new id |
| Business or input validation (`VALIDATION_ERROR`, `ValidationError`, `INVALID_ACCOUNT`, ...) | the typed exception | no | fix the order |
| 401 after a fresh token, any 403 | `TbcUnauthorizedException`, `TbcNotAuthorizedException` | no | fix the credentials or permissions |
| 429 | `TbcTooManyRequestsException` (`$retryAfter`) | no | send again later |
| Any other 4xx that arrived in full, whatever its body (a 400 HTML page, a 404, a 422) | `TbcHttpException`, `TbcApiException` or `TbcNotFoundException` | no | read the answer and fix the request |
| The token request failed before the POST | `TbcAuthenticationException` | nothing was sent | fix the credentials or try again |
| A rule broken locally | `TbcInvalidArgumentException` | nothing was sent | fix the order |
| 207 with `failed` entries | none: read `$result->failed` | those orders were rejected | fix them and send them again |

A 4xx is taken as a refusal only when the whole answer arrived. When the connection breaks after a 4xx status line, the SDK cannot read what TBC said, so it reports the outcome as unknown rather than trust the status alone.

Give every order a `transferExternalId` and every batch a `batchTransferExternalId`: TBC refuses a second single transfer with the same id, and the id is the only way to find an order whose answer was lost. Without one, the orders can only be found in Business Internet Banking.

## Errors

Every exception an SDK call throws extends `TbcSdkException`, whatever the HTTP client underneath threw.

| Exception | When | What to do |
|-----------|------|------------|
| `TbcConfigurationException` | Invalid configuration, missing credentials, a token cache store that is unknown or fails | Fix the configuration |
| `TbcAuthenticationException` | The token request failed; `$status`, `$error`, `$errorDescription` from `{error, error_description}` | Check the credentials, the environment and the scopes |
| `TbcInvalidArgumentException` | A rule is broken; nothing was sent. `$errors` lists every broken rule | Fix the input |
| `TbcConnectionException` | The request could not be sent or its answer could not be read in full: no connection, a timeout, a cut connection, or anything else the HTTP client threw (a GET was already retried). `$causeClass` and `$causeMessage` name what it threw; that exception itself is not kept, since it carries the request with its `Authorization` header | Try again later |
| `TbcTransferOutcomeUnknownException` | A transfer import's outcome is unknown; `$externalIds`, cause in `getPrevious()` | [Look the orders up](#never-pay-twice) |
| `TbcUnexpectedResponseException` | A 2xx that is not a JSON object or lacks a field the result needs | Report it; nothing was guessed |
| `TbcMovementListChangedException` | The movement list changed while `stream()` read it and a movement may have been skipped; `$received`, `$total` | [Read the stream again](#movements-every-page) |
| `TbcHttpException` | An HTTP error without its own class (e.g. a 400 HTML page, a 3xx); `$status`, `$body`, `$url` | Inspect `$body` |
| `TbcApiException` | An `application/problem+json` error; `$problem` holds `type`, `title`, `status`, `detail`, `code`, `traceId`, `errors`, `objectType`, `objectId` | Quote `traceId()` to TBC support |
| `TbcIncorrectInputException` | `INCORRECT_INPUT_DATA`, `ValidationError` (also when the code comes only in `type`) | Fix the input; `errors()` has the field messages |
| `TbcInvalidAccountException` | `INVALID_ACCOUNT` | Check the account and currency |
| `TbcUserDeletedException`, `TbcUserNotActiveException`, `TbcUserBlockedException` | `USER_IS_DELETED`, `USER_IS_NOT_ACTIVE`, `USER_IS_BLOCKED` (all extend `TbcUserStateException`) | Fix the linked Business Internet Banking user |
| `TbcDomainException` | `DomainError`; base of the account and user errors | |
| `TbcNotAuthorizedException` | `NOT_AUTHORIZED`, `ForbiddenError`, or any 403 | Grant the permission to the integration and its user |
| `TbcUnauthorizedException` | `Unauthorized`, or any 401, after a fresh token | Check the credentials |
| `TbcNotFoundException` | `ObjectNotFound`, or any 404, e.g. an unknown transfer | |
| `TbcMovementNotFoundException` | `MOVEMENT_NOT_FOUND` (extends `TbcNotFoundException`) | |
| `TbcTooManyRequestsException` | Any 429; `$retryAfter` from the header | Wait and try again |
| `TbcDuplicatedTransferException` | `DUPLICATED_SINGLE_TRANSFER_REQUEST` | Look the order up; do not resend |
| `TbcBusinessValidationException` | `VALIDATION_ERROR`, e.g. a debit account not assigned to the client | Fix the order |
| `TbcGeneralErrorException` | `GENERAL_ERROR`, `SystemError`, `ApplicationError` under any status, or any other 5xx, whatever the body | Try a GET again later; for a transfer see [Never pay twice](#never-pay-twice) |

The status classes (401, 403, 404, 429, 5xx) apply whatever the body is, problem details, an OAuth error or an HTML page; a documented title or code wins when there is one. JSON is decoded by the SDK itself, so `Response::$defaultJsonDecodingFlags = JSON_THROW_ON_ERROR` in your app never leaks a `JsonException`.

```php
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcApiException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcInvalidAccountException;

try {
    Tbc::accounts()->balance()->get('GE48TB7873440574631292', 'GEL');
} catch (TbcInvalidAccountException $e) {
    // unknown account or currency
} catch (TbcApiException $e) {
    report($e);          // the message carries the title, detail and traceId
    $e->traceId();       // quote it to TBC support
    $e->errors();        // field-level validation messages
}
```

## Retries and timeouts

| Situation | GET (accounts, status, lookups) | Transfer POST | Token request |
|---|---|---|---|
| Connection failure, timeout, or any other failure to send the request or read its answer | retried, up to `TBC_HTTP_RETRY_TIMES` attempts | never retried; outcome unknown | retried once |
| 502, 503, 504 | retried, up to `TBC_HTTP_RETRY_TIMES` attempts | never retried; outcome unknown | not retried |
| 500 and other 5xx | not retried | never retried; outcome unknown | not retried |
| 401 | once more with a new token | once more with a new token | not retried |
| 403 with a token taken from the cache | once more with a new token (the accounts API documents 403 for an expired token) | never retried | |
| 408, 409, 425 | not retried | never retried; outcome unknown | not retried |
| Any other 4xx | not retried | not retried | not retried |
| 3xx | never followed, not retried | never followed; outcome unknown | never followed |

Every request carries `TBC_HTTP_CONNECT_TIMEOUT` and `TBC_HTTP_TIMEOUT`. Redirects are not followed, so a request and its token never go to another host.

## Tokens

Each part of the API gets its own client-credentials token: account calls ask for `bab_accounts`, transfer calls for `bab_transfers`, so an integration with only one of the two permissions works. Tokens are kept in memory and in the Laravel cache until `TBC_TOKEN_CACHE_SAFETY_TTL` seconds before they expire. The cache key includes the token URL, the client ID and the scope, so test and production tokens, or two integrations, never mix.

## Testing your application

The SDK uses Laravel's HTTP client, so `Http::fake()` works. Fake the token endpoint and the calls your code makes:

```php
use GiorgiGrdzelidze\TbcSdk\Facades\Tbc;
use Illuminate\Support\Facades\Http;

Http::fake([
    'api.tbcbank.ge/oauth/token' => Http::response([
        'access_token' => 'fake-token', 'token_type' => 'Bearer', 'expires_in' => 3600,
    ]),
    'api.tbcbank.ge/bab/v1/accounts/*/balances/GEL' => Http::response(
        '{"currentBalance": 5000, "availableBalance": 1702.30, "overdraftLimit": null, "currency": "GEL"}',
    ),
    'api.tbcbank.ge/bab/v1/transfers/single' => Http::response([
        'succeeded' => [['position' => 1, 'transferId' => 502341]],
        'failed' => [],
    ], 207),
]);

$balance = Tbc::accounts()->balance()->get('GE48TB7873440574631292', 'GEL');

assert($balance->availableBalance === '1702.30');

Http::assertSent(fn ($request) => str_ends_with($request->url(), '/balances/GEL'));
```

Pass the body as a JSON string, as above, when the exact digits matter: an array is encoded by Laravel, which writes `1702.30` as `1702.3`. To test how your code handles a lost answer, fake the transfer URL with `fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout')` and assert that it calls `findId()` before sending again. Under `Http::preventStrayRequests()` a call you did not fake does not throw Laravel's own exception: a read throws `TbcConnectionException` with Laravel's stray-request message in it, a transfer import throws `TbcTransferOutcomeUnknownException` with that exception as its `getPrevious()`, and an unfaked token URL throws `TbcAuthenticationException`.

## The sandbox

TBC's test environment, `https://test-api.tbcbank.ge`, runs on mocked, predefined data. Nothing reaches a real banking system.

1. Create a developer account on [developers.tbcbank.ge](https://developers.tbcbank.ge) and log in.
2. Create an App.
3. On the App's page enable the products **BIS - Accounts - Test** and/or **BIS - Transfers - Test**.
4. The App's **Key** and **Secret** are your test client ID and secret:

```dotenv
TBC_ENVIRONMENT=test
TBC_CLIENT_ID=your-app-key
TBC_CLIENT_SECRET=your-app-secret
```

The sandbox answers only the exact requests TBC lists under "Test Scenarios - Accounts" and "Test Scenarios - Transfers"; other parameter combinations may return undefined results. This package's tests rebuild every documented scenario with the SDK and compare the URL or body with the documentation, so calls like these match:

```php
use GiorgiGrdzelidze\TbcSdk\Accounts\Endpoints\MovementsEndpoint;

$day = fn (string $date) => CarbonImmutable::parse($date, MovementsEndpoint::TIMEZONE);

// Accounts scenario 1: 11 GEL transactions in June 2026
Tbc::accounts()->movements()->page('GE48TB7873440574631292', 'GEL', $day('2026-06-01'), $day('2026-06-30'), 0, 100);

// Scenario 3: paging, 35 movements in pages of 20
Tbc::accounts()->movements()->page(from: $day('2026-02-01'), to: $day('2026-06-30'), pageIndex: 1, pageSize: 20);

// Scenario 9: LastMovementTimeStamp
Tbc::accounts()->movements()->page(pageSize: 100, lastMovementTimestamp: $day('2026-06-09'));

// Balance scenarios: GEL (standard), USD (overdraft), EUR (blocked funds)
Tbc::accounts()->balance()->get('GE48TB7873440574631292', 'EUR');
```

The transfer scenarios use the test accounts `GE29TB7777777777777777` and `GE29TB9999999999999999`, in GEL, USD or EUR.

## Security

- The client secret and the access tokens are not properties of any SDK object, nor of anything those objects point to. `var_dump()`, `print_r()`, `var_export()`, an `(array)` cast, `json_encode()` and Symfony's `dump()`/`dd()` of `ClientCredentials`, the token manager, an `AccessToken`, the HTTP client, the endpoints or the `Tbc` client show neither. `Tbc::config()` carries no secret. `ClientCredentials`, `AccessToken`, the token manager and the client refuse to be serialized, and the first three cannot be cloned. `AccessToken::toArray()` leaves the token out; `token()` returns it.
- An SDK exception never keeps the HTTP client's own exception, which holds the request with its `Authorization` header: only its class and message are kept, with the token, the secret and the Basic credentials replaced should they appear in that message. The same goes for an exception of the token cache store. Dumping, logging or serializing an SDK exception and its `getPrevious()` chain shows no token and no secret.
- Tokens, the secret and every argument that carries a request or a response are marked `#[\SensitiveParameter]`, so the SDK's own stack frames hold none of them even with `zend.exception_ignore_args=0`.
- What the SDK cannot hide: your application's own objects. `config('tbc-sdk.client_secret')` holds the secret, the token cache store holds the tokens, and a faked `Http` records the requests it saw.
- Exception messages contain URLs, account numbers and TBC's error texts; treat your logs accordingly.
- Only `https` URLs are accepted, and redirects are never followed.
- Keep `TBC_CLIENT_SECRET` out of version control like any other secret. When the admin links another user to the integration, only that user can see the Client ID and Secret in Business Internet Banking.

## Where TBC's docs disagree

The SDK reads both forms where the documentation names a field two ways:

- single transfer import result: `succeeded` (examples) and `succeed` (guide table); the id as `transferId` (guide, sandbox) and `id` (API reference);
- single transfer status: `singleTransferData` (guide) and `transferData` (API reference);
- batch id lookup: `batchId`, and `batchTransferId` as a fallback;
- `transferId` is an integer in the import answer and the id lookup but a string in the status answer; every example is numeric, so the SDK uses `int` everywhere;
- `partnerAccountInfo.docTypeId`: integer (guide) or string (API reference);
- the pager: an array as documented, or a single object;
- sandbox transfer scenario 7 answers four results for three orders; the SDK requires an answer for every order sent and keeps any extra entry;
- `LastMovementTimeStamp` is a date-time on the reference page and a date in the sandbox scenario; the SDK sends the date alone at midnight and the full timestamp otherwise. Only the older reference page says it cannot be combined with other filters; the SDK enforces that.

Rules that one page marks required and another shows succeeding without (`beneficiaryName` for transfers within TBC and to other banks in GEL, `taxpayerCode`/`taxpayerName` for treasury transfers) are left to the bank.

## Testing the package

```bash
composer install
composer test       # PHPUnit
composer phpstan    # PHPStan: level max for src, level 8 for tests
composer pint -- --test
```

The fixtures in `tests/Fixtures` are the examples from TBC's documentation, kept as raw JSON so that the exact digits are tested. No test calls TBC. Every PHP example in this README is run by `tests/Unit/ReadmeExamplesTest.php` against a faked TBC.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

The MIT License (MIT). See [LICENSE.md](LICENSE.md).
