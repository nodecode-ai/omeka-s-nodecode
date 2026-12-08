<?php

declare(strict_types=1);

namespace NodecodeAi\Model;

/**
 * Typed representation of an OpenAI-compatible chat completion response.
 */
final class ChatResponse
{
    private string $content;
    private string $model;
    private ?string $finishReason;
    private int $promptTokens;
    private int $completionTokens;
    private int $totalTokens;
    /** @var array<string, mixed> */
    private array $raw;

    /**
     * @param array<string, mixed> $raw
     */
    public function __construct(
        string $content,
        string $model,
        ?string $finishReason = null,
        int $promptTokens = 0,
        int $completionTokens = 0,
        int $totalTokens = 0,
        array $raw = []
    ) {
        $this->content = $content;
        $this->model = $model;
        $this->finishReason = $finishReason;
        $this->promptTokens = $promptTokens;
        $this->completionTokens = $completionTokens;
        $this->totalTokens = $totalTokens;
        $this->raw = $raw;
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function fromApiPayload(array $payload, string $fallbackModel = ''): self
    {
        $content = '';
        $finishReason = null;

        if (isset($payload['choices'][0]) && is_array($payload['choices'][0])) {
            $choice = $payload['choices'][0];
            $msgContent = $choice['message']['content'] ?? '';
            if (is_string($msgContent)) {
                $content = trim($msgContent);
            }
            if (isset($choice['finish_reason']) && is_string($choice['finish_reason'])) {
                $finishReason = $choice['finish_reason'];
            }
        }

        $usage = is_array($payload['usage'] ?? null) ? $payload['usage'] : [];
        $promptTokens = (int) ($usage['prompt_tokens'] ?? 0);
        $completionTokens = (int) ($usage['completion_tokens'] ?? 0);
        $totalTokens = (int) ($usage['total_tokens'] ?? ($promptTokens + $completionTokens));
        $model = is_string($payload['model'] ?? null) ? $payload['model'] : $fallbackModel;

        return new self(
            $content,
            $model,
            $finishReason,
            $promptTokens,
            $completionTokens,
            $totalTokens,
            $payload
        );
    }

    public function getContent(): string
    {
        return $this->content;
    }

    public function getModel(): string
    {
        return $this->model;
    }

    public function getFinishReason(): ?string
    {
        return $this->finishReason;
    }

    public function getPromptTokens(): int
    {
        return $this->promptTokens;
    }

    public function getCompletionTokens(): int
    {
        return $this->completionTokens;
    }

    public function getTotalTokens(): int
    {
        return $this->totalTokens;
    }

    /**
     * @return array<string, mixed>
     */
    public function getRaw(): array
    {
        return $this->raw;
    }
}
