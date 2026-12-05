<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Tests\Unit;

use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcApiException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcBusinessValidationException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcDomainException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcDuplicatedTransferException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcExceptionFactory;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcGeneralErrorException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcHttpException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcIncorrectInputException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcInvalidAccountException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcMovementNotFoundException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcNotAuthorizedException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcNotFoundException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcSdkException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcTooManyRequestsException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcUnauthorizedException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcUserBlockedException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcUserDeletedException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcUserNotActiveException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcUserStateException;
use GiorgiGrdzelidze\TbcSdk\Support\ProblemDetails;
use GiorgiGrdzelidze\TbcSdk\Tests\TestCase;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Http\Client\Response;
use PHPUnit\Framework\Attributes\DataProvider;

final class ErrorMappingTest extends TestCase
{
    /**
     * @param  array<mixed>|string  $body
     */
    private function map(array|string $body, int $status): TbcHttpException
    {
        $content = is_array($body) ? (string) json_encode($body) : $body;

        return TbcExceptionFactory::fromResponse(
            new Response(new Psr7Response($status, ['Content-Type' => 'application/problem+json'], $content)),
            'https://test-api.tbcbank.ge/bab/v1/x',
        );
    }

    /**
     * @param  array<string, mixed>  $problem
     * @return array<string, mixed>
     */
    private static function problem(string $title, string $code, int $status, array $problem = []): array
    {
        return array_merge(['type' => '/error-codes#'.$code, 'title' => $title, 'status' => $status, 'code' => $code, 'traceId' => '00-abc-01'], $problem);
    }

    /**
     * Every documented accounts error, as the Errors page lists it.
     *
     * @return array<string, array{array<string, mixed>, int, class-string}>
     */
    public static function accountsErrors(): array
    {
        return [
            'INCORRECT_INPUT_DATA' => [self::problem('INCORRECT_INPUT_DATA', 'ValidationError', 400), 400, TbcIncorrectInputException::class],
            'INVALID_ACCOUNT' => [self::problem('INVALID_ACCOUNT', 'DomainError', 400), 400, TbcInvalidAccountException::class],
            'USER_IS_DELETED' => [self::problem('USER_IS_DELETED', 'DomainError', 400), 400, TbcUserDeletedException::class],
            'USER_IS_NOT_ACTIVE' => [self::problem('USER_IS_NOT_ACTIVE', 'DomainError', 400), 400, TbcUserNotActiveException::class],
            'USER_IS_BLOCKED' => [self::problem('USER_IS_BLOCKED', 'DomainError', 400), 400, TbcUserBlockedException::class],
            'NOT_AUTHORIZED' => [self::problem('NOT_AUTHORIZED', 'ForbiddenError', 403), 403, TbcNotAuthorizedException::class],
            'MOVEMENT_NOT_FOUND' => [self::problem('MOVEMENT_NOT_FOUND', 'ObjectNotFound', 404), 404, TbcMovementNotFoundException::class],
            'GENERAL_ERROR' => [self::problem('GENERAL_ERROR', 'SystemError', 500), 500, TbcGeneralErrorException::class],
        ];
    }

    /**
     * Every documented transfers error code. Their titles are free text.
     *
     * @return array<string, array{array<string, mixed>, int, class-string}>
     */
    public static function transfersErrors(): array
    {
        return [
            'ValidationError' => [self::problem('One or more validation errors occurred', 'ValidationError', 400), 400, TbcIncorrectInputException::class],
            'DUPLICATED_SINGLE_TRANSFER_REQUEST' => [self::problem('Duplicated Single Transfer Request', 'DUPLICATED_SINGLE_TRANSFER_REQUEST', 400), 400, TbcDuplicatedTransferException::class],
            'VALIDATION_ERROR' => [self::problem('Business validation message', 'VALIDATION_ERROR', 400), 400, TbcBusinessValidationException::class],
            'DomainError' => [self::problem('Domain logic validation error', 'DomainError', 400), 400, TbcDomainException::class],
            'Unauthorized' => [self::problem('Unauthorized access', 'Unauthorized', 401), 401, TbcUnauthorizedException::class],
            'ObjectNotFound' => [self::problem('Requested object was not found', 'ObjectNotFound', 404), 404, TbcNotFoundException::class],
            'SystemError' => [self::problem('An error occurred while processing your request', 'SystemError', 500), 500, TbcGeneralErrorException::class],
            'ApplicationError' => [self::problem('Application logic validation error', 'ApplicationError', 500), 500, TbcGeneralErrorException::class],
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  class-string  $expected
     */
    #[DataProvider('accountsErrors')]
    #[DataProvider('transfersErrors')]
    public function test_documented_error_maps_to_its_exception(array $body, int $status, string $expected): void
    {
        $e = $this->map($body, $status);

        $this->assertSame($expected, $e::class);
        $this->assertInstanceOf(TbcApiException::class, $e);
        $this->assertSame($status, $e->status);
        $this->assertSame($status, $e->getCode());
        $this->assertSame('00-abc-01', $e->traceId());
        $this->assertSame($body['title'], $e->title());
        $this->assertSame($body['code'], $e->errorCode());
        $this->assertStringContainsString('(traceId 00-abc-01)', $e->getMessage());
    }

    public function test_hierarchy_lets_callers_catch_groups(): void
    {
        $this->assertInstanceOf(TbcDomainException::class, $this->map(self::problem('INVALID_ACCOUNT', 'DomainError', 400), 400));
        $this->assertInstanceOf(TbcUserStateException::class, $this->map(self::problem('USER_IS_BLOCKED', 'DomainError', 400), 400));
        $this->assertInstanceOf(TbcNotFoundException::class, $this->map(self::problem('MOVEMENT_NOT_FOUND', 'ObjectNotFound', 404), 404));
        $this->assertInstanceOf(TbcSdkException::class, $this->map('x', 500));
    }

    /**
     * @return array<string, array{string, int, class-string}>
     */
    public static function documentedFixtures(): array
    {
        return [
            'incorrect input' => ['errors/incorrect_input', 400, TbcIncorrectInputException::class],
            'invalid account' => ['errors/invalid_account', 400, TbcInvalidAccountException::class],
            'not authorized' => ['errors/not_authorized', 403, TbcNotAuthorizedException::class],
            'movement not found' => ['errors/movement_not_found', 404, TbcMovementNotFoundException::class],
            'general error' => ['errors/general_error', 500, TbcGeneralErrorException::class],
            'duplicated transfer' => ['errors/duplicated_transfer', 400, TbcDuplicatedTransferException::class],
            'transfer validation' => ['errors/transfer_validation', 400, TbcIncorrectInputException::class],
            'debit account not assigned' => ['errors/debit_account_not_assigned', 400, TbcBusinessValidationException::class],
            'unauthorized' => ['errors/unauthorized', 401, TbcUnauthorizedException::class],
            'application error' => ['errors/application_error', 500, TbcGeneralErrorException::class],
            'transfer not found' => ['errors/transfer_not_found', 404, TbcNotFoundException::class],
        ];
    }

    /**
     * @param  class-string  $expected
     */
    #[DataProvider('documentedFixtures')]
    public function test_documented_examples_map(string $fixture, int $status, string $expected): void
    {
        $this->assertSame($expected, $this->map($this->fixture($fixture), $status)::class);
    }

    public function test_problem_fields_are_kept(): void
    {
        $e = $this->map($this->fixture('errors/transfer_not_found'), 404);
        $this->assertInstanceOf(TbcApiException::class, $e);

        $this->assertSame('Transfer', $e->problem->objectType);
        $this->assertSame('184729', $e->problem->objectId);
        $this->assertSame('/error-codes#ObjectNotFound', $e->problem->type);
        $this->assertSame(404, $e->problem->status);
        $this->assertSame('https://test-api.tbcbank.ge/bab/v1/x', $e->url);
        $this->assertNotNull($e->body);

        $validation = $this->map($this->fixture('errors/transfer_validation'), 400);
        $this->assertInstanceOf(TbcApiException::class, $validation);
        $this->assertSame(
            ['SingleTransferOrders[0].CreditAccount.AccountNumber' => ["'Account Number' is not in the correct format."]],
            $validation->errors(),
        );
    }

    public function test_message_carries_title_detail_and_trace_id(): void
    {
        $e = $this->map($this->fixture('errors/invalid_account'), 400);

        $this->assertSame(
            'TBC error 400 INVALID_ACCOUNT: No account with number GE29TB1234567890123456 and currency code GEL found. (traceId 00-fff3ca7a96741a2e2ddbc5d97ad7a3c0-0f3cb5edd8663fc7-01)',
            $e->getMessage(),
        );

        // A detail equal to the title is not repeated.
        $this->assertSame(
            'TBC error 400 Duplicated Single Transfer Request (traceId 00-b450c0c29009389e751e5b4d54c9-dc7dd6bc42abfa20-01)',
            $this->map($this->fixture('errors/duplicated_transfer'), 400)->getMessage(),
        );
    }

    public function test_title_wins_over_code(): void
    {
        // INVALID_ACCOUNT carries the generic DomainError code; the title decides.
        $this->assertSame(TbcInvalidAccountException::class, $this->map(self::problem('INVALID_ACCOUNT', 'DomainError', 400), 400)::class);
    }

    /**
     * @return array<string, array{array<string, mixed>, int, class-string}>
     */
    public static function fallbacks(): array
    {
        return [
            'unknown code on 401' => [['title' => 'Nope', 'code' => 'Strange'], 401, TbcUnauthorizedException::class],
            'unknown code on 403' => [['title' => 'Nope'], 403, TbcNotAuthorizedException::class],
            'unknown code on 404' => [['title' => 'Nope'], 404, TbcNotFoundException::class],
            'unknown code on 503' => [['title' => 'Nope'], 503, TbcGeneralErrorException::class],
            'unknown code on 409' => [['title' => 'Nope'], 409, TbcApiException::class],
            'only a trace id' => [['traceId' => 't'], 422, TbcApiException::class],
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  class-string  $expected
     */
    #[DataProvider('fallbacks')]
    public function test_fallback_by_status(array $body, int $status, string $expected): void
    {
        $this->assertSame($expected, $this->map($body, $status)::class);
    }

    public function test_non_problem_bodies_give_a_plain_http_exception(): void
    {
        foreach (['<html>oops</html>', '', '{"message":"x"}', '[1,2]'] as $body) {
            $e = $this->map($body, 400);

            $this->assertSame(TbcHttpException::class, $e::class, $body);
            $this->assertSame(400, $e->status);
            $this->assertSame($body, $e->body);
            $this->assertSame('TBC HTTP error 400 for https://test-api.tbcbank.ge/bab/v1/x', $e->getMessage());
        }
    }

    public function test_problem_details_tolerates_odd_shapes(): void
    {
        $problem = ProblemDetails::fromArray([
            'title' => 'X',
            'status' => '400',
            'errors' => ['a' => 'single message', 'b' => [1, ['nested' => true]]],
            'detail' => ['not' => 'a string'],
        ]);

        $this->assertSame(400, $problem->status);
        $this->assertNull($problem->detail);
        $this->assertSame(['a' => ['single message'], 'b' => ['1', '{"nested":true}']], $problem->errors);
        $this->assertSame('X', $problem->toArray()['title']);
        $this->assertNull(ProblemDetails::fromArray([])->toArray()['errors']);
        $this->assertFalse(ProblemDetails::matches(['message' => 'x']));
    }

    public function test_a_problem_without_code_falls_back_to_the_fragment_of_its_type(): void
    {
        $e = $this->map([
            'type' => '/error-codes#ValidationError',
            'title' => 'One or more validation errors occurred.',
            'status' => 400,
            'errors' => ['command' => ['The command field is required.']],
        ], 400);

        $this->assertInstanceOf(TbcIncorrectInputException::class, $e);
        $this->assertSame(['command' => ['The command field is required.']], $e->errors());
    }

    /**
     * @return array<string, array{int, string, class-string}>
     */
    public static function statusFallbacks(): array
    {
        return [
            '401 oauth body' => [401, '{"error":"invalid_token","error_description":"expired"}', TbcUnauthorizedException::class],
            '401 empty' => [401, '', TbcUnauthorizedException::class],
            '403 html' => [403, '<html>Forbidden</html>', TbcNotAuthorizedException::class],
            '404 html' => [404, '<html>Not found</html>', TbcNotFoundException::class],
            '429 empty' => [429, '', TbcTooManyRequestsException::class],
            '500 html' => [500, '<html>error</html>', TbcGeneralErrorException::class],
            '502 html' => [502, '<html>Bad gateway</html>', TbcGeneralErrorException::class],
            '503 list' => [503, '[1]', TbcGeneralErrorException::class],
            '504 empty' => [504, '', TbcGeneralErrorException::class],
        ];
    }

    /**
     * @param  class-string  $class
     */
    #[DataProvider('statusFallbacks')]
    public function test_the_status_picks_the_class_whatever_the_body(int $status, string $body, string $class): void
    {
        $e = $this->map($body, $status);

        $this->assertInstanceOf($class, $e);
        $this->assertSame($status, $e->status);
        $this->assertSame($body, $e->body);
        $this->assertStringContainsString((string) $status, $e->getMessage());
    }

    public function test_a_json_throw_flag_set_for_the_whole_app_does_not_change_the_mapping(): void
    {
        $this->throwOnJsonErrorsAppWide();

        $e = $this->map('<html>Bad gateway</html>', 502);

        $this->assertInstanceOf(TbcGeneralErrorException::class, $e);
    }
}
