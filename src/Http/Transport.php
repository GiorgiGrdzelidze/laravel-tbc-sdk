<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Http;

use Closure;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcConnectionException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcSdkException;
use GiorgiGrdzelidze\TbcSdk\Support\TbcConfig;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Sleep;
use Throwable;
use WeakMap;

/**
 * The one place a request leaves the SDK: the API calls and the token request.
 *
 * Whatever is thrown while a request is sent or its answer is read becomes a
 * TbcConnectionException. The HTTP factory is kept out of the object's
 * properties, so a dump of the SDK does not walk into the application.
 *
 * @internal
 */
final class Transport
{
    /** @var WeakMap<self, Factory>|null */
    private static ?WeakMap $factories = null;

    public function __construct(Factory $http, private readonly TbcConfig $config)
    {
        self::factories()[$this] = $http;
    }

    private function __clone() {}

    /**
     * @param  Closure(PendingRequest): Response  $send  Sends the prepared request.
     * @param  int  $attempts  How often the request may be sent when it fails to go through; 1 for a transfer.
     * @param  list<int>  $retriedStatuses  Answers after which another attempt is made.
     * @param  list<string>  $secrets  Values that must never show up in an exception message.
     *
     * @throws TbcConnectionException
     */
    public function send(
        string $method,
        string $url,
        #[\SensitiveParameter] Closure $send,
        int $attempts = 1,
        array $retriedStatuses = [],
        #[\SensitiveParameter] array $secrets = [],
    ): Response {
        for ($attempt = 1; ; $attempt++) {
            try {
                $response = $send($this->pending());
                $response->body();

                if ($attempt >= $attempts || ! in_array($response->status(), $retriedStatuses, true)) {
                    return $response;
                }
            } catch (TbcSdkException $e) {
                throw $e;
            } catch (Throwable $e) {
                if ($attempt >= $attempts) {
                    throw TbcConnectionException::causedBy($method, $url, $e, $secrets);
                }
            }

            if ($this->config->retrySleepMs > 0) {
                Sleep::usleep($this->config->retrySleepMs * 1000);
            }
        }
    }

    /**
     * @return WeakMap<self, Factory>
     */
    private static function factories(): WeakMap
    {
        return self::$factories ??= new WeakMap;
    }

    private function pending(): PendingRequest
    {
        return self::factories()[$this]
            ->acceptJson()
            ->withoutRedirecting()
            ->withOptions(['http_errors' => false])
            ->connectTimeout($this->config->connectTimeout)
            ->timeout($this->config->timeout);
    }
}
