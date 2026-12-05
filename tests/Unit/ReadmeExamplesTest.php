<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Tests\Unit;

use GiorgiGrdzelidze\TbcSdk\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Runs every PHP example of the README against a faked TBC, so an example that
 * no longer matches the API fails here.
 */
final class ReadmeExamplesTest extends TestCase
{
    /**
     * Variables the examples take from the examples before them.
     */
    private const PRELUDE = <<<'PHP'
        $from = \Carbon\CarbonImmutable::parse('2026-04-01');
        $to = \Carbon\CarbonImmutable::parse('2026-04-30');
        $balance = \GiorgiGrdzelidze\TbcSdk\Facades\Tbc::accounts()->balance()->get('GE48TB7873440574631292', 'GEL');
        $movement = \GiorgiGrdzelidze\TbcSdk\Facades\Tbc::accounts()->movements()->find('018745219864.1');
        $order = new \GiorgiGrdzelidze\TbcSdk\Transfers\Dto\SingleTransferOrder(
            debitAccount: new \GiorgiGrdzelidze\TbcSdk\Transfers\Dto\AccountIdentification('GE29TB7777777777777777', 'GEL'),
            transferType: \GiorgiGrdzelidze\TbcSdk\Transfers\Enums\TransferType::ToOwnAccount,
            amount: new \GiorgiGrdzelidze\TbcSdk\Transfers\Dto\Money('10.00', 'GEL'),
            description: 'Invoice 42',
            creditAccount: new \GiorgiGrdzelidze\TbcSdk\Transfers\Dto\AccountIdentification('GE29TB9999999999999999', 'GEL'),
            position: 1,
            transferExternalId: 'INV-42',
        );
        $result = \GiorgiGrdzelidze\TbcSdk\Facades\Tbc::transfers()->single()->import([$order]);
        $batch = \GiorgiGrdzelidze\TbcSdk\Facades\Tbc::transfers()->batch()->import(new \GiorgiGrdzelidze\TbcSdk\Transfers\Dto\BatchTransfer(
            debitAccount: new \GiorgiGrdzelidze\TbcSdk\Transfers\Dto\AccountIdentification('GE29TB7777777777777777', 'GEL'),
            transferOrders: [new \GiorgiGrdzelidze\TbcSdk\Transfers\Dto\BatchTransferOrder(
                transferType: \GiorgiGrdzelidze\TbcSdk\Transfers\Enums\TransferType::ToOwnAccount,
                amount: new \GiorgiGrdzelidze\TbcSdk\Transfers\Dto\Money('1', 'GEL'),
                description: 'Salary',
                creditAccount: new \GiorgiGrdzelidze\TbcSdk\Transfers\Dto\AccountIdentification('GE29TB9999999999999999', 'GEL'),
            )],
            batchTransferExternalId: 'SALARY-2026-11',
        ));

        PHP;

    /**
     * @return array<string, array{string, string}>
     */
    public static function examples(): array
    {
        $readme = (string) file_get_contents(__DIR__.'/../../README.md');
        preg_match_all('/^```php\n(.*?)^```/ms', $readme, $blocks);

        $uses = [];
        foreach ($blocks[1] as $block) {
            preg_match_all('/^use [^;]+;$/m', $block, $lines);
            foreach ($lines[0] as $line) {
                $uses[$line] = true;
            }
        }
        $header = implode("\n", array_keys($uses))."\n";

        $examples = [];
        foreach ($blocks[1] as $index => $block) {
            $body = (string) preg_replace('/^use [^;]+;$/m', '', $block);
            $line = substr_count(substr($readme, 0, (int) strpos($readme, $block)), "\n") + 1;
            $examples["README line {$line}"] = [$header, $body];
        }

        return $examples;
    }

    public function test_the_readme_has_examples_to_run(): void
    {
        $this->assertGreaterThan(15, count(self::examples()));
    }

    #[DataProvider('examples')]
    public function test_readme_example_runs(string $header, string $body): void
    {
        if (str_contains($body, 'Http::fake(')) {
            config(['tbc-sdk.environment' => 'production']);
            $code = $header.$body;
        } else {
            Http::preventStrayRequests();
            Http::fake(fn (Request $request) => $this->answer($request));
            $code = $header.self::PRELUDE.$body;
        }

        $this->runExample($code);

        $this->addToAssertionCount(1);
    }

    private function runExample(string $code): void
    {
        eval($code);
    }

    private function answer(Request $request): mixed
    {
        $path = (string) parse_url($request->url(), PHP_URL_PATH);
        $movement = ['movementId' => '018745219864.1', 'amount' => 1280.75, 'currency' => 'GEL', 'isDebit' => true, 'statusCode' => 0, 'transactionType' => 30];

        return match (true) {
            $path === '/oauth/token' => Http::response($this->tokenResponse()),
            str_contains($path, '/balances/') => Http::response('{"currentBalance": 5000, "availableBalance": 1702.30, "overdraftLimit": null, "currency": "GEL"}'),
            $path === '/bab/v1/accounts/statements' => Http::response($this->rawFixture('accounts/statement')),
            str_starts_with($path, '/bab/v1/accounts/movements/') => Http::response(['transaction' => $movement]),
            $path === '/bab/v1/accounts/movements' => Http::response(['transactions' => [$movement], 'pager' => [['pageIndex' => 0, 'pageSize' => 700]], 'total' => 1]),
            $path === '/bab/v1/transfers/single' => Http::response($this->importAnswer($request), 207),
            $path === '/bab/v1/transfers/batch' => Http::response(['batchTransferId' => 184729], 201),
            str_ends_with($path, '/status') => Http::response($this->fixture('transfers/batch_status_reference')),
            str_starts_with($path, '/bab/v1/transfers/single/') => Http::response(['transferId' => 502341]),
            str_starts_with($path, '/bab/v1/transfers/batch/') => Http::response(['batchId' => 184729]),
            default => $this->fail("The README example called {$request->method()} {$path}, which the fake does not know."),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function importAnswer(Request $request): array
    {
        $body = json_decode($request->body(), true);
        $orders = is_array($body) && is_array($body['singleTransferOrders'] ?? null) ? $body['singleTransferOrders'] : [];

        $succeeded = [];
        foreach (array_values($orders) as $index => $order) {
            $position = is_array($order) && isset($order['position']) ? $order['position'] : $index + 1;
            $succeeded[] = ['position' => $position, 'transferId' => 502341 + $index];
        }

        return ['succeeded' => $succeeded, 'failed' => []];
    }
}
