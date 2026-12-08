<?php

declare(strict_types=1);

namespace NodecodeAi\Http;

final class HttpResponse
{
    private int $statusCode;
    private string $body;
    /** @var array<string, string> */
    private array $headers;

    /**
     * @param array<string, string> $headers
     */
    public function __construct(int $statusCode, string $body, array $headers = [])
    {
        $this->statusCode = $statusCode;
        $this->body = $body;
        $normalized = [];
        foreach ($headers as $k => $v) {
            $normalized[strtolower($k)] = trim($v);
        }
        $this->headers = $normalized;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    /**
     * @return array<string, string>
     */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    public function getHeader(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }
}
