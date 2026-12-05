<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Http;

use GiorgiGrdzelidze\TbcSdk\Auth\TokenManager;
use GiorgiGrdzelidze\TbcSdk\Contracts\HttpClientContract;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcConnectionException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcExceptionFactory;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcUnexpectedResponseException;
use GiorgiGrdzelidze\TbcSdk\Support\Json;
use GiorgiGrdzelidze\TbcSdk\Support\TbcConfig;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * Attaches the Bearer token, renews a refused token once, retries a GET on
 * transient failures, and turns every answer into an array or a typed exception.
 * Everything it throws is a TbcSdkException.
 */
final class HttpClient implements HttpClientContract
{
    /** Gateway answers after which a GET is tried again. */
    public const RETRIED_STATUSES = [502, 503, 504];

    private readonly Transport $transport;

    public function __construct(
        Factory $http,
        private readonly TokenManager $tokens,
        private readonly TbcConfig $config,
    ) {
        $this->transport = new Transport($http, $config);
    }

    /** {@inheritDoc} */
    public function get(string $domain, string $url, array $query = []): array
    {
        return $this->request('get', $domain, $url, $query);
    }

    /** {@inheritDoc} */
    public function post(string $domain, string $url, array $body = []): array
    {
        return $this->request('post', $domain, $url, $body);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<mixed>
     */
    private function request(string $method, string $domain, string $url, array $data): array
    {
        $heldToken = $this->tokens->has($domain);
        $response = $this->send($method, $domain, $url, $data);

        // A 401 means the token was refused before the request was processed, so
        // one more try with a new token cannot run a transfer twice. The accounts
        // API documents 403 for an expired token, so a GET made with a token taken
        // from the cache gets the same second try; a POST answered 403 never does.
        if ($response->status() === 401 || ($response->status() === 403 && $method === 'get' && $heldToken)) {
            $this->tokens->forget($domain);
            $response = $this->send($method, $domain, $url, $data);
        }

        if (! $response->successful()) {
            throw TbcExceptionFactory::fromResponse($response, $url);
        }

        return Json::decodeObject($response->body()) ?? throw new TbcUnexpectedResponseException(
            'TBC answered '.strtoupper($method)." {$url} with HTTP {$response->status()} and a body that is not a JSON object.",
        );
    }

    /**
     * Only a GET is tried again. A transfer POST may already have reached the
     * bank, so sending it again could pay twice.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws TbcConnectionException
     */
    private function send(string $method, string $domain, string $url, array $data): Response
    {
        $token = $this->tokens->for($domain);

        if ($method === 'get') {
            return $this->transport->send(
                'GET',
                $url,
                static fn (PendingRequest $request): Response => $request->withToken($token)->get($url, $data),
                $this->config->retryTimes,
                self::RETRIED_STATUSES,
                [$token],
            );
        }

        $body = Json::encode($data);

        return $this->transport->send(
            'POST',
            $url,
            static fn (PendingRequest $request): Response => $request->withToken($token)->withBody($body, 'application/json')->post($url),
            secrets: [$token],
        );
    }

    /**
     * The token manager, for manual token operations.
     */
    public function tokens(): TokenManager
    {
        return $this->tokens;
    }
}
