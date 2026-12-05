<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Contracts;

/**
 * Token-aware HTTP client used by all SDK endpoints.
 */
interface HttpClientContract
{
    /**
     * Send an authenticated GET request and return the decoded JSON object.
     *
     * Numbers with a fraction or an exponent come back as their exact strings.
     *
     * @param  string  $domain  'accounts' or 'transfers', which picks the token scope.
     * @param  array<string, scalar>  $query
     * @return array<mixed>
     */
    public function get(string $domain, string $url, array $query = []): array;

    /**
     * Send an authenticated POST request with a JSON body and return the decoded JSON object.
     *
     * Sent once; only a 401 sends it again with a new token. A JsonNumber in the
     * body is written as its exact literal.
     *
     * @param  array<string, mixed>  $body
     * @return array<mixed>
     */
    public function post(string $domain, string $url, array $body = []): array;
}
