<?php

declare(strict_types=1);

namespace NodecodeAi\Http;

use NodecodeAi\Exception\TransportException;

interface HttpTransportInterface
{
    /**
     * Execute an HTTP request without following redirects (to prevent Bearer token leakage).
     *
     * @param array<string, string> $headers
     * @throws TransportException
     */
    public function send(
        string $method,
        string $url,
        array $headers = [],
        ?string $body = null,
        int $timeoutSeconds = 60
    ): HttpResponse;
}
