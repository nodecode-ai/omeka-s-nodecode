<?php

declare(strict_types=1);

namespace NodecodeAi\Exception;

class RateLimitException extends NodecodeException
{
    private ?int $retryAfterSeconds;

    public function __construct(string $message, ?int $retryAfterSeconds = null, int $code = 429, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
        $this->retryAfterSeconds = $retryAfterSeconds;
    }

    public function getRetryAfterSeconds(): ?int
    {
        return $this->retryAfterSeconds;
    }
}
